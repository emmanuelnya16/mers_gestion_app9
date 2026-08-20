<?php

namespace App\Controller\Centre;

use App\Entity\Etudiant;
use App\Entity\HistoriqueNiveau;
use App\Entity\Paiement;
use App\Repository\EtudiantRepository;
use App\Repository\NiveauRepository;
use App\Repository\SalleRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/centre/etudiants')]
class EtudiantController extends AbstractController
{
    public function __construct(
        private ApiResponseService   $api,
        private EtudiantRepository   $etudiantRepo,
        private NiveauRepository     $niveauRepo,
        private SalleRepository      $salleRepo,
        private EntityManagerInterface $em,
    ) {}

    // ── GET /api/centre/etudiants ─────────────────────────────
    #[Route('', name: 'centre_etudiants_list', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        if (!$centre) {
            return $this->api->forbidden('Aucun centre associé à votre compte');
        }

        $qb = $this->etudiantRepo->createQueryBuilder('e')
            ->leftJoin('e.niveau', 'n')
            ->leftJoin('e.salle', 's')
            ->addSelect('n', 's')
            ->where('e.centre = :centre')
            ->setParameter('centre', $centre)
            ->orderBy('e.createdAt', 'DESC');

        // Filtre par niveau
        if ($niveauId = $request->query->get('niveauId')) {
            $qb->andWhere('e.niveau = :niveau')
               ->setParameter('niveau', $niveauId);
        }

        // Filtre par statut paiement
        if ($statut = $request->query->get('statutPaiement')) {
            $qb->andWhere('e.statutPaiement = :statut')
               ->setParameter('statut', $statut);
        }

        // Filtre par statut étudiant
        if ($statutEtudiant = $request->query->get('statut')) {
            $qb->andWhere('e.statut = :statutEtudiant')
               ->setParameter('statutEtudiant', $statutEtudiant);
        }

        // Filtre vorbereitung
        if ($request->query->has('vorbereitung')) {
            $qb->andWhere('e.estVorbereitung = :vorb')
               ->setParameter('vorb', (bool)$request->query->get('vorbereitung'));
        }

        // Recherche par nom
        if ($search = $request->query->get('search')) {
            $qb->andWhere('e.nom LIKE :search')
               ->setParameter('search', '%' . $search . '%');
        }

        $etudiants = $qb->getQuery()->getResult();

        $data = array_map(fn(Etudiant $e) => $this->formatEtudiant($e), $etudiants);

        return $this->api->success($data);
    }

    // ── GET /api/centre/etudiants/{id} ────────────────────────
    #[Route('/{id}', name: 'centre_etudiants_show', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $etudiant = $this->getEtudiantDuCentre($id);

        if ($etudiant instanceof JsonResponse) {
            return $etudiant;
        }

        return $this->api->success($this->formatEtudiantComplet($etudiant));
    }

    // ── POST /api/centre/etudiants ────────────────────────────
    #[Route('', name: 'centre_etudiants_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        if (!$centre) {
            return $this->api->forbidden('Aucun centre associé à votre compte');
        }

        $data = json_decode($request->getContent(), true);

        // ── Validation étape 1 — Infos personnelles ───────────
        if (empty($data['nom'])) {
            return $this->api->error('Le nom est obligatoire');
        }
        if (empty($data['dateNaissance'])) {
            return $this->api->error('La date de naissance est obligatoire');
        }
        if (empty($data['telephone'])) {
            return $this->api->error('Le téléphone est obligatoire');
        }
        if (empty($data['telephoneRepresentant'])) {
            return $this->api->error('Le téléphone du représentant est obligatoire');
        }

        // ── Validation étape 2 — Niveau ───────────────────────
        if (empty($data['niveauId'])) {
            return $this->api->error('Le niveau est obligatoire');
        }

        $niveau = $this->niveauRepo->find($data['niveauId']);
        if (!$niveau) {
            return $this->api->notFound('Niveau introuvable');
        }
        if (!$niveau->isActif()) {
            return $this->api->error('Ce niveau est désactivé');
        }

        // ── Validation étape 3 — Paiement ────────────────────
        if (!isset($data['montantAvance'])) {
            return $this->api->error('Le montant de l\'avance est obligatoire');
        }
        if (empty($data['methodePaiement'])) {
            return $this->api->error('La méthode de paiement est obligatoire');
        }

        $methodePaiement = strtolower(trim($data['methodePaiement']));
        if (in_array($methodePaiement, ['especes', 'espèces', 'espece', 'espèce'])) {
            $methodePaiement = 'especes';
        } elseif (in_array($methodePaiement, ['mobile money', 'mobile_money', 'momo', 'orange money', 'om'])) {
            $methodePaiement = 'mobile_money';
        } else {
            return $this->api->error('Méthode de paiement invalide : especes ou mobile_money');
        }

        // ── Calculs financiers ────────────────────────────────
        $montantNiveau    = (float) $niveau->getMontant();
        $hasReduction     = (bool)  ($data['hasReduction'] ?? false);
        $montantReduction = $hasReduction ? (float)($data['reductionAmount'] ?? 0) : 0;
        $montantNet       = max(0, $montantNiveau - $montantReduction);
        $montantAvance    = (float) $data['montantAvance'];
        $montantRestant   = max(0, $montantNet - $montantAvance);
        $nombreTranches   = (int)   ($data['installmentsCount'] ?? 0);

        // Validation cohérence financière
        if ($montantAvance < 0) {
            return $this->api->error('Le montant de l\'avance ne peut pas être négatif');
        }
        if ($montantAvance > $montantNet) {
            return $this->api->error('L\'avance ne peut pas dépasser le montant net');
        }
        if ($montantReduction > $montantNiveau) {
            return $this->api->error('La réduction ne peut pas dépasser le prix du niveau');
        }
        if (!in_array($nombreTranches, [0, 1, 2, 3])) {
            return $this->api->error('Le nombre de tranches doit être 0, 1, 2 ou 3');
        }

        // ── Salle (optionnelle) ───────────────────────────────
        $salle = null;
        if (!empty($data['salleId'])) {
            $salle = $this->salleRepo->find($data['salleId']);
            if (!$salle) {
                return $this->api->notFound('Salle introuvable');
            }
            // Vérifier que la salle appartient au centre
            if ($salle->getCentre()->getId() !== $centre->getId()) {
                return $this->api->forbidden('Cette salle n\'appartient pas à votre centre');
            }
            // Vérifier la capacité
            if ($salle->getNbEtudiantsActifs() >= $salle->getCapaciteMax()) {
                return $this->api->error('Cette salle est complète');
            }
        }

        // ── Création de l'étudiant ────────────────────────────
        $etudiant = new Etudiant();
        $etudiant->setCentre($centre);
        $etudiant->setNiveau($niveau);
        $etudiant->setSalle($salle);
        $etudiant->setNom($data['nom']);
        $etudiant->setDateNaissance(new \DateTime($data['dateNaissance']));
        $etudiant->setTelephone($data['telephone']);
        $etudiant->setEmail($data['email'] ?? null);
        $etudiant->setNomRepresentant($data['representativeName'] ?? null);
        $etudiant->setTelephoneRepresentant($data['telephoneRepresentant']);
        $etudiant->setEstVorbereitung((bool)($data['isVorbereitung'] ?? false));

        // Financier
        $etudiant->setMontantNiveau((string)$montantNiveau);
        $etudiant->setHasReduction($hasReduction);
        $etudiant->setMontantReduction((string)$montantReduction);
        $etudiant->setMontantNet((string)$montantNet);
        $etudiant->setMontantAvance((string)$montantAvance);
        $etudiant->setMontantRestant((string)$montantRestant);
        $etudiant->setMethodePaiement($methodePaiement);
        $etudiant->setNombreTranches($nombreTranches);

        // Statut paiement
        if ($montantRestant <= 0) {
            $etudiant->setStatutPaiement('solde');
        } else {
            $etudiant->setStatutPaiement('en_cours');
        }

        $this->em->persist($etudiant);

        // ── Création du paiement de l'avance ──────────────────
        if ($montantAvance > 0) {
            $paiement = new Paiement();
            $paiement->setEtudiant($etudiant);
            $paiement->setEnregistrePar($user);
            $paiement->setMontant((string)$montantAvance);
            $paiement->setMethodePaiement($methodePaiement);
            $paiement->setDateVersement(new \DateTime());
            $paiement->setNotes("Avance lors de l'inscription au niveau " . $niveau->getCode());
            $this->em->persist($paiement);
        }

        $this->em->flush();

        return $this->api->success(
            $this->formatEtudiantComplet($etudiant),
            'Étudiant inscrit avec succès',
            201
        );
    }

    // ── PUT /api/centre/etudiants/{id} ────────────────────────
    #[Route('/{id}', name: 'centre_etudiants_update', methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $etudiant = $this->getEtudiantDuCentre($id);
        if ($etudiant instanceof JsonResponse) return $etudiant;

        $data = json_decode($request->getContent(), true);

        if (!empty($data['nom']))               $etudiant->setNom($data['nom']);
        if (!empty($data['telephone']))         $etudiant->setTelephone($data['telephone']);
        if (array_key_exists('email', $data))              $etudiant->setEmail($data['email']);
        if (array_key_exists('nomRepresentant', $data))    $etudiant->setNomRepresentant($data['nomRepresentant']);
        if (!empty($data['telephoneRepresentant']))
            $etudiant->setTelephoneRepresentant($data['telephoneRepresentant']);
        if (!empty($data['dateNaissance']))
            $etudiant->setDateNaissance(new \DateTime($data['dateNaissance']));

        // Changement de salle
        if (array_key_exists('salleId', $data)) {
            $salleId = $data['salleId'];
            if ($salleId === null || $salleId === '' || $salleId === 0) {
                $etudiant->setSalle(null);
            } else {
                $salle = $this->salleRepo->find($salleId);
                if (!$salle) return $this->api->notFound('Salle introuvable');

                /** @var \App\Entity\User $user */
                $user = $this->getUser();
                if ($salle->getCentre()->getId() !== $user->getCentre()->getId()) {
                    return $this->api->forbidden('Cette salle n\'appartient pas à votre centre');
                }

                // Vérifier la capacité s'il change de salle
                $ancienneSalle = $etudiant->getSalle();
                if ($ancienneSalle?->getId() !== $salle->getId()) {
                    if ($salle->getNbEtudiantsActifs() >= $salle->getCapaciteMax()) {
                        return $this->api->error(
                            'Salle complète : ' . $salle->getNbEtudiantsActifs() .
                            '/' . $salle->getCapaciteMax() . ' étudiants'
                        );
                    }
                }
                $etudiant->setSalle($salle);
            }
        }

        $this->em->flush();

        return $this->api->success(
            $this->formatEtudiant($etudiant),
            'Étudiant mis à jour'
        );
    }

    // ── PATCH /api/centre/etudiants/{id}/salle ────────────────
    #[Route('/{id}/salle', name: 'centre_etudiants_changer_salle', methods: ['PATCH'])]
    public function changerSalle(int $id, Request $request): JsonResponse
    {
        $etudiant = $this->getEtudiantDuCentre($id);
        if ($etudiant instanceof JsonResponse) return $etudiant;

        $data = json_decode($request->getContent(), true);

        if (!array_key_exists('salleId', $data)) {
            return $this->api->error('Le champ salleId est requis (null pour désaffecter)');
        }

        if ($data['salleId'] === null) {
            $etudiant->setSalle(null);
        } else {
            $salle = $this->salleRepo->find($data['salleId']);
            if (!$salle) {
                return $this->api->notFound('Salle introuvable');
            }

            /** @var \App\Entity\User $user */
            $user = $this->getUser();
            if ($salle->getCentre()->getId() !== $user->getCentre()->getId()) {
                return $this->api->forbidden('Cette salle n\'appartient pas à votre centre');
            }

            // Vérifier capacité seulement si changement effectif de salle
            $ancienneSalle = $etudiant->getSalle();
            if ($ancienneSalle?->getId() !== $salle->getId()) {
                if ($salle->getNbEtudiantsActifs() >= $salle->getCapaciteMax()) {
                    return $this->api->error(
                        'Salle complète : ' . $salle->getNbEtudiantsActifs() .
                        '/' . $salle->getCapaciteMax() . ' étudiants'
                    );
                }
            }

            $etudiant->setSalle($salle);
        }

        $this->em->flush();

        return $this->api->success(
            $this->formatEtudiant($etudiant),
            $data['salleId'] === null ? 'Étudiant retiré de la salle' : 'Salle mise à jour'
        );
    }

    // ── PATCH /api/centre/etudiants/{id}/niveau ───────────────
    // Passage au niveau suivant
    #[Route('/{id}/niveau', name: 'centre_etudiants_changer_niveau', methods: ['PATCH'])]
    public function changerNiveau(int $id, Request $request): JsonResponse
    {
        $etudiant = $this->getEtudiantDuCentre($id);
        if ($etudiant instanceof JsonResponse) return $etudiant;

        $data = json_decode($request->getContent(), true);

        if (empty($data['niveauId'])) {
            return $this->api->error('Le niveauId est obligatoire');
        }

        $nouveauNiveau = $this->niveauRepo->find($data['niveauId']);
        if (!$nouveauNiveau) return $this->api->notFound('Niveau introuvable');
        if (!$nouveauNiveau->isActif()) return $this->api->error('Ce niveau est désactivé');

        $ancienNiveau = $etudiant->getNiveau();

        // 1. Enregistrer le passage dans l'historique
        $historique = new HistoriqueNiveau();
        $historique->setEtudiant($etudiant);
        $historique->setAncienNiveau($ancienNiveau);
        $historique->setNouveauNiveau($nouveauNiveau);
        $historique->setMotif('passage');
        $historique->setEnregistrePar($this->getUser());
        $historique->setNotes($data['notes'] ?? 'Passage de niveau');
        $this->em->persist($historique);

        // 2. Mettre à jour l'étudiant pour le nouveau niveau (nouveau prix)
        $etudiant->setNiveau($nouveauNiveau);
        $etudiant->setMontantNiveau($nouveauNiveau->getMontant());
        $etudiant->setHasReduction(false);
        $etudiant->setMontantReduction('0.00');
        $etudiant->setMontantNet($nouveauNiveau->getMontant());
        
        $montantAvance = (float)($data['montantAvance'] ?? 0);
        $etudiant->setMontantAvance((string)$montantAvance);
        $etudiant->setMontantRestant((string)($nouveauNiveau->getMontant() - $montantAvance));
        $etudiant->setStatutPaiement(($nouveauNiveau->getMontant() - $montantAvance) <= 0 ? 'solde' : 'en_cours');
        $etudiant->setNombreTranches((int)($data['installmentsCount'] ?? 0));

        // 3. Si une avance a été versée pour ce niveau
        if ($montantAvance > 0) {
            $paiement = new Paiement();
            $paiement->setEtudiant($etudiant);
            $paiement->setEnregistrePar($this->getUser());
            $paiement->setMontant((string)$montantAvance);
            $paiement->setMethodePaiement($data['methodePaiement'] ?? 'especes');
            $paiement->setDateVersement(new \DateTime());
            $paiement->setNotes("Avance de passage au niveau " . $nouveauNiveau->getCode());
            $this->em->persist($paiement);
        }

        $this->em->flush();

        return $this->api->success(
            $this->formatEtudiant($etudiant),
            'Passage au niveau ' . $nouveauNiveau->getCode() . ' effectué'
        );
    }

    // ── PATCH /api/centre/etudiants/{id}/archiver ─────────────
    #[Route('/{id}/archiver', name: 'centre_etudiants_archiver', methods: ['PATCH'])]
    public function archiver(int $id): JsonResponse
    {
        $etudiant = $this->getEtudiantDuCentre($id);
        if ($etudiant instanceof JsonResponse) return $etudiant;

        $etudiant->setStatut('archive');
        $this->em->flush();

        return $this->api->success(null, 'Étudiant archivé');
    }

    // ── DELETE /api/centre/etudiants/{id} ─────────────────────
    #[Route('/{id}', name: 'centre_etudiants_delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $etudiant = $this->getEtudiantDuCentre($id);
        if ($etudiant instanceof JsonResponse) return $etudiant;

        $this->em->remove($etudiant);
        $this->em->flush();

        return $this->api->success(null, 'Étudiant supprimé avec succès');
    }

    // ── GET /api/centre/etudiants/{id}/historique ─────────────
    #[Route('/{id}/historique', name: 'centre_etudiants_historique', methods: ['GET'])]
    public function historique(int $id): JsonResponse
    {
        $etudiant = $this->getEtudiantDuCentre($id);
        if ($etudiant instanceof JsonResponse) return $etudiant;

        $historiques = $this->em->getRepository(HistoriqueNiveau::class)
            ->findBy(['etudiant' => $etudiant], ['createdAt' => 'ASC']);

        $data = array_map(fn(HistoriqueNiveau $h) => [
            'id'            => $h->getId(),
            'ancienNiveau'  => [
                'code'    => $h->getAncienNiveau()->getCode(),
                'libelle' => $h->getAncienNiveau()->getLibelle(),
            ],
            'nouveauNiveau' => [
                'code'    => $h->getNouveauNiveau()->getCode(),
                'libelle' => $h->getNouveauNiveau()->getLibelle(),
            ],
            'motif'         => $h->getMotif(),
            'notes'         => $h->getNotes(),
            'createdAt'     => $h->getCreatedAt()->format('Y-m-d H:i:s'),
        ], $historiques);

        return $this->api->success($data);
    }

    // ── Helpers privés ────────────────────────────────────────

    private function getEtudiantDuCentre(int $id): Etudiant|JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        if (!$centre) {
            return $this->api->forbidden('Aucun centre associé à votre compte');
        }

        $etudiant = $this->etudiantRepo->find($id);

        if (!$etudiant) {
            return $this->api->notFound('Étudiant introuvable');
        }

        // Vérifier que l'étudiant appartient au centre connecté
        if ($etudiant->getCentre()->getId() !== $centre->getId()) {
            return $this->api->forbidden('Cet étudiant n\'appartient pas à votre centre');
        }

        return $etudiant;
    }

    private function formatEtudiant(Etudiant $e): array
    {
        return [
            'id'              => $e->getId(),
            'nom'             => $e->getNom(),
            'dateNaissance'   => $e->getDateNaissance()->format('Y-m-d'),
            'telephone'       => $e->getTelephone(),
            'email'           => $e->getEmail(),
            'nomRepresentant' => $e->getNomRepresentant(),
            'telephoneRepresentant' => $e->getTelephoneRepresentant(),
            'niveau'          => [
                'id'      => $e->getNiveau()->getId(),
                'code'    => $e->getNiveau()->getCode(),
                'libelle' => $e->getNiveau()->getLibelle(),
            ],
            'salle'           => $e->getSalle() ? [
                'id'  => $e->getSalle()->getId(),
                'nom' => $e->getSalle()->getNom(),
            ] : null,
            'estVorbereitung' => $e->isEstVorbereitung(),
            'statut'          => $e->getStatut(),
            'statutPaiement'  => $e->getStatutPaiement(),
            'montantNiveau'   => $e->getMontantNiveau(),
            'montantNet'      => $e->getMontantNet(),
            'montantAvance'   => $e->getMontantAvance(),
            'montantRestant'  => $e->getMontantRestant(),
            'hasReduction'    => $e->isHasReduction(),
            'montantReduction'=> $e->getMontantReduction(),
            'methodePaiement' => $e->getMethodePaiement(),
            'nombreTranches'  => $e->getNombreTranches(),
            'dateInscription' => $e->getDateInscription()->format('Y-m-d'),
            'createdAt'       => $e->getCreatedAt()->format('Y-m-d H:i:s'),
        ];
    }

    private function formatEtudiantComplet(Etudiant $e): array
    {
        $base = $this->formatEtudiant($e);

        // Paiements
        $paiements = [];
        foreach ($e->getPaiements() as $p) {
            $paiements[] = [
                'id'             => $p->getId(),
                'montant'        => $p->getMontant(),
                'methodePaiement'=> $p->getMethodePaiement(),
                'referencePaiement' => $p->getReferencePaiement(),
                'numeroCheque'   => $p->getNumeroCheque(),
                'notes'          => $p->getNotes(),
                'dateVersement'  => $p->getDateVersement()->format('Y-m-d'),
                'enregistrePar'  => $p->getEnregistrePar()->getNom(),
            ];
        }

        $base['paiements'] = $paiements;

        return $base;
    }
}