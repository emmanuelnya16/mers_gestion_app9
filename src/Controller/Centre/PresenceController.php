<?php

namespace App\Controller\Centre;

use App\Entity\Presence;
use App\Repository\EtudiantRepository;
use App\Repository\PresenceRepository;
use App\Repository\SalleRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/centre/presences')]
class PresenceController extends AbstractController
{
    public function __construct(
        private ApiResponseService     $api,
        private PresenceRepository     $presenceRepo,
        private EtudiantRepository     $etudiantRepo,
        private SalleRepository        $salleRepo,
        private EntityManagerInterface $em,
    ) {}

    // ── GET /api/centre/presences/salle/{salleId}/semaine ─────
    // Grille de présence d'une salle pour une semaine donnée
    #[Route('/salle/{salleId}/semaine', name: 'centre_presences_semaine', methods: ['GET'])]
    public function semaine(int $salleId, Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        $salle = $this->salleRepo->find($salleId);

        if (!$salle) {
            return $this->api->notFound('Salle introuvable');
        }

        if ($user->getRole() !== 'admin' && (!$centre || $salle->getCentre()->getId() !== $centre->getId())) {
            return $this->api->forbidden('Cette salle n\'appartient pas à votre centre');
        }

        // Date de début de semaine (lundi par défaut ou date fournie)
        $dateDebut = $request->query->get('dateDebut')
            ? new \DateTime($request->query->get('dateDebut'))
            : $this->getLundiDeLaSemaine();

        // Construire les 6 jours (Lundi → Samedi)
        $jours = [];
        for ($i = 0; $i < 6; $i++) {
            $jour = clone $dateDebut;
            $jour->modify("+{$i} day");
            $jours[] = $jour;
        }

        // Récupérer les étudiants actifs de cette salle
        $etudiants = $this->etudiantRepo->createQueryBuilder('e')
            ->where('e.salle = :salle')
            ->andWhere('e.statut = :statut')
            ->setParameter('salle', $salle)
            ->setParameter('statut', 'actif')
            ->orderBy('e.nom', 'ASC')
            ->getQuery()
            ->getResult();

        // Récupérer toutes les présences de la salle sur cette semaine
        $dateDebutStr = $dateDebut->format('Y-m-d');
        $dateFin      = clone $dateDebut;
        $dateFin->modify('+5 days');
        $dateFinStr   = $dateFin->format('Y-m-d');

        $presences = $this->presenceRepo->createQueryBuilder('p')
            ->where('p.salle = :salle')
            ->andWhere('p.dateSeance BETWEEN :debut AND :fin')
            ->setParameter('salle', $salle)
            ->setParameter('debut', $dateDebutStr)
            ->setParameter('fin', $dateFinStr)
            ->getQuery()
            ->getResult();

        // Indexer les présences par [etudiantId][date]
        $presencesIndex = [];
        foreach ($presences as $presence) {
            $eid  = $presence->getEtudiant()->getId();
            $date = $presence->getDateSeance()->format('Y-m-d');
            $presencesIndex[$eid][$date] = $presence;
        }

        // Construire la grille
        $grille = [];
        foreach ($etudiants as $etudiant) {
            $ligneJours    = [];
            $nbPresent     = 0;
            $nbAbsent      = 0;
            $nbRetard      = 0;
            $nbNonRenseigne = 0;

            foreach ($jours as $jour) {
                $dateStr   = $jour->format('Y-m-d');
                $eid       = $etudiant->getId();
                $presence  = $presencesIndex[$eid][$dateStr] ?? null;

                $statutJour = $presence ? $presence->getStatut() : 'non_renseigne';

                if ($statutJour === 'present') $nbPresent++;
                elseif ($statutJour === 'absent') $nbAbsent++;
                elseif ($statutJour === 'retard') $nbRetard++;
                else $nbNonRenseigne++;

                $ligneJours[] = [
                    'date'          => $dateStr,
                    'jourSemaine'   => $this->getNomJour($jour),
                    'presenceId'    => $presence?->getId(),
                    'statut'        => $statutJour,
                    'heureArrivee'  => $presence?->getHeureArrivee()?->format('H:i'),
                    'motifAbsence'  => $presence?->getMotifAbsence(),
                    'justifie'      => $presence?->isJustifie() ?? false,
                ];
            }

            // Calcul du taux de présence (présent + retard / jours renseignés)
            $joursRenseignes = $nbPresent + $nbAbsent + $nbRetard;
            $tauxPresence    = $joursRenseignes > 0
                ? round((($nbPresent + $nbRetard) / $joursRenseignes) * 100, 1)
                : null;

            $grille[] = [
                'etudiant' => [
                    'id'       => $etudiant->getId(),
                    'nom'      => $etudiant->getNom(),
                    'niveau'   => $etudiant->getNiveau()->getCode(),
                ],
                'jours'          => $ligneJours,
                'nbPresent'      => $nbPresent,
                'nbAbsent'       => $nbAbsent,
                'nbRetard'       => $nbRetard,
                'nbNonRenseigne' => $nbNonRenseigne,
                'tauxPresence'   => $tauxPresence,
            ];
        }

        // Totaux par jour
        $totauxParJour = [];
        foreach ($jours as $jour) {
            $dateStr   = $jour->format('Y-m-d');
            $nbPresents = 0;
            foreach ($presences as $p) {
                if ($p->getDateSeance()->format('Y-m-d') === $dateStr
                    && in_array($p->getStatut(), ['present', 'retard'])) {
                    $nbPresents++;
                }
            }
            $totauxParJour[] = [
                'date'        => $dateStr,
                'jourSemaine' => $this->getNomJour($jour),
                'nbPresents'  => $nbPresents,
                'total'       => count($etudiants),
                'taux'        => count($etudiants) > 0
                    ? round(($nbPresents / count($etudiants)) * 100, 1)
                    : 0,
            ];
        }

        return $this->api->success([
            'salle' => [
                'id'          => $salle->getId(),
                'nom'         => $salle->getNom(),
                'capaciteMax' => $salle->getCapaciteMax(),
                'nbEtudiants' => count($etudiants),
            ],
            'semaine' => [
                'debut' => $dateDebut->format('Y-m-d'),
                'fin'   => $dateFin->format('Y-m-d'),
            ],
            'grille'        => $grille,
            'totauxParJour' => $totauxParJour,
        ]);
    }

    // ── POST /api/centre/presences ────────────────────────────
    // Saisir ou mettre à jour une présence
    #[Route('', name: 'centre_presences_create', methods: ['POST'])]
    public function upsert(Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        $data = json_decode($request->getContent(), true);

        // ── Validation ────────────────────────────────────────
        if (empty($data['etudiantId'])) {
            return $this->api->error('L\'etudiantId est obligatoire');
        }
        if (empty($data['salleId'])) {
            return $this->api->error('Le salleId est obligatoire');
        }
        if (empty($data['dateSeance'])) {
            return $this->api->error('La dateSeance est obligatoire');
        }
        if (empty($data['statut'])) {
            return $this->api->error('Le statut est obligatoire');
        }

        $statutsValides = ['present', 'absent', 'retard', 'non_renseigne'];
        if (!in_array($data['statut'], $statutsValides)) {
            return $this->api->error('Statut invalide : present | absent | retard | non_renseigne');
        }

        // ── Récupération des entités ──────────────────────────
        $etudiant = $this->etudiantRepo->find($data['etudiantId']);
        if (!$etudiant) return $this->api->notFound('Étudiant introuvable');

        if ($user->getRole() !== 'admin' && (!$centre || $etudiant->getCentre()->getId() !== $centre->getId())) {
            return $this->api->forbidden('Cet étudiant n\'appartient pas à votre centre');
        }

        $salle = $this->salleRepo->find($data['salleId']);
        if (!$salle) return $this->api->notFound('Salle introuvable');

        if ($user->getRole() !== 'admin' && (!$centre || $salle->getCentre()->getId() !== $centre->getId())) {
            return $this->api->forbidden('Cette salle n\'appartient pas à votre centre');
        }

        $dateSeance = new \DateTime($data['dateSeance']);

        // ── Upsert — créer ou mettre à jour ───────────────────
        $presence = $this->presenceRepo->findOneBy([
            'etudiant'   => $etudiant,
            'salle'      => $salle,
            'dateSeance' => $dateSeance,
        ]);

        if (!$presence) {
            $presence = new Presence();
            $presence->setEtudiant($etudiant);
            $presence->setSalle($salle);
            $presence->setDateSeance($dateSeance);
            $this->em->persist($presence);
        }

        $presence->setStatut($data['statut']);
        $presence->setEnregistrePar($user);

        // Heure d'arrivée (pour les retards)
        if (!empty($data['heureArrivee'])) {
            $presence->setHeureArrivee(
                \DateTime::createFromFormat('H:i', $data['heureArrivee']) ?: null
            );
        }

        // Motif d'absence
        if (isset($data['motifAbsence'])) {
            $presence->setMotifAbsence($data['motifAbsence'] ?: null);
        }

        // Justification
        if (isset($data['justifie'])) {
            $presence->setJustifie((bool)$data['justifie']);
        }

        $this->em->flush();

        return $this->api->success(
            $this->formatPresence($presence),
            'Présence enregistrée'
        );
    }

    // ── POST /api/centre/presences/bulk ───────────────────────
    // Saisie groupée — toute une colonne (un jour pour toute la salle)
    #[Route('/bulk', name: 'centre_presences_bulk', methods: ['POST'])]
    public function bulk(Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        $data = json_decode($request->getContent(), true);

        if (empty($data['salleId']) || empty($data['dateSeance']) || empty($data['presences'])) {
            return $this->api->error('salleId, dateSeance et presences sont obligatoires');
        }

        $salle = $this->salleRepo->find($data['salleId']);
        if (!$salle) return $this->api->notFound('Salle introuvable');

        if ($user->getRole() !== 'admin' && (!$centre || $salle->getCentre()->getId() !== $centre->getId())) {
            return $this->api->forbidden('Cette salle n\'appartient pas à votre centre');
        }

        $dateSeance = new \DateTime($data['dateSeance']);
        $resultats  = [];
        $erreurs    = [];

        foreach ($data['presences'] as $item) {
            if (empty($item['etudiantId']) || empty($item['statut'])) {
                continue;
            }

            $etudiant = $this->etudiantRepo->find($item['etudiantId']);
            if (!$etudiant || ($user->getRole() !== 'admin' && (!$centre || $etudiant->getCentre()->getId() !== $centre->getId()))) {
                $erreurs[] = 'Étudiant ' . $item['etudiantId'] . ' introuvable ou non autorisé';
                continue;
            }

            // Upsert
            $presence = $this->presenceRepo->findOneBy([
                'etudiant'   => $etudiant,
                'salle'      => $salle,
                'dateSeance' => $dateSeance,
            ]);

            if (!$presence) {
                $presence = new Presence();
                $presence->setEtudiant($etudiant);
                $presence->setSalle($salle);
                $presence->setDateSeance($dateSeance);
                $this->em->persist($presence);
            }

            $presence->setStatut($item['statut']);
            $presence->setEnregistrePar($user);
            if (!empty($item['motifAbsence'])) $presence->setMotifAbsence($item['motifAbsence']);
            if (isset($item['justifie']))       $presence->setJustifie((bool)$item['justifie']);
            if (!empty($item['heureArrivee'])) {
                $presence->setHeureArrivee(
                    \DateTime::createFromFormat('H:i', $item['heureArrivee']) ?: null
                );
            }

            $resultats[] = $item['etudiantId'];
        }

        $this->em->flush();

        return $this->api->success([
            'enregistres' => count($resultats),
            'erreurs'     => $erreurs,
        ], count($resultats) . ' présence(s) enregistrée(s)');
    }

    // ── GET /api/centre/presences/etudiant/{id} ───────────────
    // Historique des présences d'un étudiant
    #[Route('/etudiant/{id}', name: 'centre_presences_etudiant', methods: ['GET'])]
    public function byEtudiant(int $id, Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        $etudiant = $this->etudiantRepo->find($id);
        if (!$etudiant) return $this->api->notFound('Étudiant introuvable');

        if ($user->getRole() !== 'admin' && (!$centre || $etudiant->getCentre()->getId() !== $centre->getId())) {
            return $this->api->forbidden('Accès non autorisé');
        }

        $qb = $this->presenceRepo->createQueryBuilder('p')
            ->where('p.etudiant = :etudiant')
            ->setParameter('etudiant', $etudiant)
            ->orderBy('p.dateSeance', 'DESC');

        if ($dateDebut = $request->query->get('dateDebut')) {
            $qb->andWhere('p.dateSeance >= :dateDebut')
               ->setParameter('dateDebut', new \DateTime($dateDebut));
        }

        if ($dateFin = $request->query->get('dateFin')) {
            $qb->andWhere('p.dateSeance <= :dateFin')
               ->setParameter('dateFin', new \DateTime($dateFin));
        }

        $presences = $qb->getQuery()->getResult();

        // Calcul des statistiques
        $total       = count($presences);
        $nbPresent   = 0;
        $nbAbsent    = 0;
        $nbRetard    = 0;

        foreach ($presences as $p) {
            if ($p->isPresent())  $nbPresent++;
            if ($p->isAbsent())   $nbAbsent++;
            if ($p->isRetard())   $nbRetard++;
        }

        $joursRenseignes = $nbPresent + $nbAbsent + $nbRetard;
        $tauxPresence    = $joursRenseignes > 0
            ? round((($nbPresent + $nbRetard) / $joursRenseignes) * 100, 1)
            : 0;

        return $this->api->success([
            'etudiant' => [
                'id'    => $etudiant->getId(),
                'nom'   => $etudiant->getNom(),
                'niveau'=> $etudiant->getNiveau()->getCode(),
            ],
            'statistiques' => [
                'total'          => $total,
                'nbPresent'      => $nbPresent,
                'nbAbsent'       => $nbAbsent,
                'nbRetard'       => $nbRetard,
                'tauxPresence'   => $tauxPresence,
            ],
            'presences' => array_map(fn(Presence $p) => $this->formatPresence($p), $presences),
        ]);
    }

    // ── Helpers ───────────────────────────────────────────────

    private function getLundiDeLaSemaine(): \DateTime
    {
        $lundi = new \DateTime();
        $jourSemaine = (int)$lundi->format('N'); // 1=lundi, 7=dimanche
        $lundi->modify('-' . ($jourSemaine - 1) . ' days');
        $lundi->setTime(0, 0, 0);
        return $lundi;
    }

    private function getNomJour(\DateTime $date): string
    {
        $jours = ['Lundi','Mardi','Mercredi','Jeudi','Vendredi','Samedi','Dimanche'];
        return $jours[(int)$date->format('N') - 1];
    }

    private function formatPresence(Presence $p): array
    {
        return [
            'id'            => $p->getId(),
            'etudiant'      => [
                'id'  => $p->getEtudiant()->getId(),
                'nom' => $p->getEtudiant()->getNom(),
            ],
            'salle'         => [
                'id'  => $p->getSalle()->getId(),
                'nom' => $p->getSalle()->getNom(),
            ],
            'dateSeance'    => $p->getDateSeance()->format('Y-m-d'),
            'jourSemaine'   => $this->getNomJour(
                \DateTime::createFromInterface($p->getDateSeance())
            ),
            'statut'        => $p->getStatut(),
            'heureArrivee'  => $p->getHeureArrivee()?->format('H:i'),
            'motifAbsence'  => $p->getMotifAbsence(),
            'justifie'      => $p->isJustifie(),
            'enregistrePar' => $p->getEnregistrePar()->getNom(),
            'createdAt'     => $p->getCreatedAt()->format('Y-m-d H:i:s'),
        ];
    }
}