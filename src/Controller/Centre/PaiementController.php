<?php

namespace App\Controller\Centre;

use App\Entity\Paiement;
use App\Repository\EtudiantRepository;
use App\Repository\PaiementRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\NotificationService;

#[Route('/api/centre/paiements')]
class PaiementController extends AbstractController
{
    public function __construct(
        private ApiResponseService     $api,
        private PaiementRepository     $paiementRepo,
        private EtudiantRepository     $etudiantRepo,
        private EntityManagerInterface $em,
        private NotificationService    $notificationService, // ← ajouter
    ) {}

    // ── GET /api/centre/paiements ─────────────────────────────
    // Historique de tous les versements du centre
    #[Route('', name: 'centre_paiements_list', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        if (!$centre) {
            return $this->api->forbidden('Aucun centre associé à votre compte');
        }

        $qb = $this->paiementRepo->createQueryBuilder('p')
            ->leftJoin('p.etudiant', 'e')
            ->leftJoin('e.niveau', 'n')
            ->addSelect('e', 'n')
            ->where('e.centre = :centre')
            ->setParameter('centre', $centre)
            ->orderBy('p.dateVersement', 'DESC');

        // Filtre par méthode de paiement
        if ($methode = $request->query->get('methode')) {
            $qb->andWhere('p.methodePaiement = :methode')
               ->setParameter('methode', $methode);
        }

        // Filtre par date début
        if ($dateDebut = $request->query->get('dateDebut')) {
            $qb->andWhere('p.dateVersement >= :dateDebut')
               ->setParameter('dateDebut', new \DateTime($dateDebut));
        }

        // Filtre par date fin
        if ($dateFin = $request->query->get('dateFin')) {
            $qb->andWhere('p.dateVersement <= :dateFin')
               ->setParameter('dateFin', new \DateTime($dateFin));
        }

        // Filtre par étudiant
        if ($etudiantId = $request->query->get('etudiantId')) {
            $qb->andWhere('e.id = :etudiantId')
               ->setParameter('etudiantId', $etudiantId);
        }

        $paiements = $qb->getQuery()->getResult();

        // Calcul du total encaissé sur la période
        $totalEncaisse = array_reduce(
            $paiements,
            fn($carry, Paiement $p) => $carry + (float)$p->getMontant(),
            0
        );

        $data = array_map(fn(Paiement $p) => $this->formatPaiement($p), $paiements);

        return $this->api->success([
            'paiements'      => $data,
            'totalEncaisse'  => $totalEncaisse,
            'nombreVersements' => count($paiements),
        ]);
    }

    // ── GET /api/centre/paiements/encours ─────────────────────
    // Liste des étudiants avec solde restant (en_cours + en_retard)
    #[Route('/encours', name: 'centre_paiements_encours', methods: ['GET'])]
    public function encours(): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        if (!$centre) {
            return $this->api->forbidden('Aucun centre associé à votre compte');
        }

        $etudiants = $this->etudiantRepo->createQueryBuilder('e')
            ->leftJoin('e.niveau', 'n')
            ->addSelect('n')
            ->where('e.centre = :centre')
            ->andWhere('e.statutPaiement IN (:statuts)')
            ->andWhere('e.statut = :statut')
            ->setParameter('centre', $centre)
            ->setParameter('statuts', ['en_cours', 'en_retard'])
            ->setParameter('statut', 'actif')
            ->orderBy('e.statutPaiement', 'DESC') // en_retard en premier
            ->addOrderBy('e.nom', 'ASC')
            ->getQuery()
            ->getResult();

        $data = array_map(fn($e) => [
            'id'              => $e->getId(),
            'nom'             => $e->getNom(),
            'telephone'       => $e->getTelephone(),
            'niveau'          => [
                'code'    => $e->getNiveau()->getCode(),
                'libelle' => $e->getNiveau()->getLibelle(),
            ],
            'montantNet'      => $e->getMontantNet(),
            'montantAvance'   => $e->getMontantAvance(),
            'montantRestant'  => $e->getMontantRestant(),
            'nombreTranches'  => $e->getNombreTranches(),
            'statutPaiement'  => $e->getStatutPaiement(),
            // Nombre de versements déjà effectués
            'nombreVersements' => $e->getPaiements()->count(),
        ], $etudiants);

        return $this->api->success([
            'etudiants'    => $data,
            'totalEncours' => array_sum(array_column($data, 'montantRestant')),
            'nombreDossiers' => count($data),
        ]);
    }

    // ── GET /api/centre/paiements/etudiant/{etudiantId} ───────
    // Historique des versements d'un étudiant spécifique
    #[Route('/etudiant/{etudiantId}', name: 'centre_paiements_etudiant', methods: ['GET'])]
    public function byEtudiant(int $etudiantId): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        $etudiant = $this->etudiantRepo->find($etudiantId);

        if (!$etudiant) {
            return $this->api->notFound('Étudiant introuvable');
        }

        if ($etudiant->getCentre()->getId() !== $centre->getId()) {
            return $this->api->forbidden('Cet étudiant n\'appartient pas à votre centre');
        }

        $paiements = $this->paiementRepo->findBy(
            ['etudiant' => $etudiant],
            ['dateVersement' => 'DESC']
        );

        $totalVerse = array_reduce(
            $paiements,
            fn($carry, Paiement $p) => $carry + (float)$p->getMontant(),
            0
        );

        return $this->api->success([
            'etudiant' => [
                'id'             => $etudiant->getId(),
                'nom'            => $etudiant->getNom(),
                'niveau'         => $etudiant->getNiveau()->getCode(),
                'montantNet'     => $etudiant->getMontantNet(),
                'montantRestant' => $etudiant->getMontantRestant(),
                'statutPaiement' => $etudiant->getStatutPaiement(),
            ],
            'paiements'    => array_map(fn(Paiement $p) => $this->formatPaiement($p), $paiements),
            'totalVerse'   => $totalVerse,
            'nombreVersements' => count($paiements),
        ]);
    }

    // ── POST /api/centre/paiements ────────────────────────────
    // Enregistrer un nouveau versement
    #[Route('', name: 'centre_paiements_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        if (!$centre) {
            return $this->api->forbidden('Aucun centre associé à votre compte');
        }

        $data = json_decode($request->getContent(), true);

        // ── Validation ────────────────────────────────────────
        if (empty($data['etudiantId'])) {
            return $this->api->error('L\'etudiantId est obligatoire');
        }

        if (empty($data['montant']) || (float)$data['montant'] <= 0) {
            return $this->api->error('Le montant doit être supérieur à 0');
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
            return $this->api->error('Méthode invalide : especes ou mobile_money');
        }

        // Référence obligatoire si Mobile Money
        if ($methodePaiement === 'mobile_money' && empty($data['referencePaiement'])) {
            return $this->api->error('La référence de transaction est obligatoire pour Mobile Money');
        }

        // ── Récupération de l'étudiant ────────────────────────
        $etudiant = $this->etudiantRepo->find($data['etudiantId']);

        if (!$etudiant) {
            return $this->api->notFound('Étudiant introuvable');
        }

        if ($etudiant->getCentre()->getId() !== $centre->getId()) {
            return $this->api->forbidden('Cet étudiant n\'appartient pas à votre centre');
        }

        if (!$etudiant->isActif()) {
            return $this->api->error('Cet étudiant est archivé');
        }

        if ($etudiant->isSolde()) {
            return $this->api->error('Le dossier de cet étudiant est déjà soldé');
        }

        // ── Validation du montant ─────────────────────────────
        $montantVerse   = (float) $data['montant'];
        $montantRestant = (float) $etudiant->getMontantRestant();

        if ($montantVerse > $montantRestant) {
            return $this->api->error(
                'Le montant versé (' . $montantVerse . ' FCFA) dépasse le reste dû (' . $montantRestant . ' FCFA)'
            );
        }

        // ── Création du paiement ──────────────────────────────
        $paiement = new Paiement();
        $paiement->setEtudiant($etudiant);
        $paiement->setEnregistrePar($user);
        $paiement->setMontant((string)$montantVerse);
        $paiement->setMethodePaiement($methodePaiement);
        $paiement->setReferencePaiement($data['referencePaiement'] ?? null);
        $paiement->setNumeroCheque($data['numeroCheque'] ?? null);
        $paiement->setNotes($data['notes'] ?? null);
        $paiement->setDateVersement(
            !empty($data['dateVersement'])
                ? new \DateTime($data['dateVersement'])
                : new \DateTime()
        );

        $this->em->persist($paiement);

        // ── Recalcul du solde de l'étudiant ───────────────────
        $nouveauRestant = $montantRestant - $montantVerse;
        $etudiant->setMontantRestant((string)max(0, $nouveauRestant));

        // Mise à jour de montantAvance (cumul de tous les versements)
        $nouveauPaye = (float)$etudiant->getMontantAvance() + $montantVerse;
        $etudiant->setMontantAvance((string)$nouveauPaye);

        // Mise à jour du statut paiement
        if ($nouveauRestant <= 0) {
            $etudiant->setStatutPaiement('solde');
        } else {
            // S'assurer qu'il repasse en en_cours s'il était en_retard
            if ($etudiant->getStatutPaiement() === 'en_retard') {
                $etudiant->setStatutPaiement('en_cours');
            }
        }

        $this->em->flush();
        // Déclencher une notification de paiement reçu
        $this->notificationService->notifierPaiementRecu(
            $user,
            $etudiant,
            $montantVerse
        );

        return $this->api->success([
            'paiement' => $this->formatPaiement($paiement),
            'etudiant' => [
                'id'             => $etudiant->getId(),
                'nom'            => $etudiant->getNom(),
                'montantNet'     => $etudiant->getMontantNet(),
                'montantPaye'    => $etudiant->getMontantAvance(),
                'montantRestant' => $etudiant->getMontantRestant(),
                'statutPaiement' => $etudiant->getStatutPaiement(),
            ],
        ], 'Versement enregistré avec succès', 201);
    }

    // ── DELETE /api/centre/paiements/{id} ─────────────────────
    // Annuler un versement (avec recalcul du solde)
    #[Route('/{id}', name: 'centre_paiements_delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        $paiement = $this->paiementRepo->find($id);

        if (!$paiement) {
            return $this->api->notFound('Paiement introuvable');
        }

        if ($paiement->getEtudiant()->getCentre()->getId() !== $centre->getId()) {
            return $this->api->forbidden('Ce paiement n\'appartient pas à votre centre');
        }

        // Recalcul inverse — on remet le montant dans le restant
        $etudiant       = $paiement->getEtudiant();
        $montantAnnule  = (float) $paiement->getMontant();

        $nouveauRestant = (float)$etudiant->getMontantRestant() + $montantAnnule;
        $etudiant->setMontantRestant((string)$nouveauRestant);

        $nouveauPaye = max(0, (float)$etudiant->getMontantAvance() - $montantAnnule);
        $etudiant->setMontantAvance((string)$nouveauPaye);

        // Repasser en en_cours si le dossier était soldé
        if ($etudiant->isSolde()) {
            $etudiant->setStatutPaiement('en_cours');
        }

        $this->em->remove($paiement);
        $this->em->flush();

        return $this->api->success([
            'etudiant' => [
                'id'             => $etudiant->getId(),
                'montantRestant' => $etudiant->getMontantRestant(),
                'statutPaiement' => $etudiant->getStatutPaiement(),
            ],
        ], 'Versement annulé — solde recalculé');
    }

    // ── Helpers ───────────────────────────────────────────────

    private function formatPaiement(Paiement $p): array
    {
        return [
            'id'                => $p->getId(),
            'etudiant'          => [
                'id'    => $p->getEtudiant()->getId(),
                'nom'   => $p->getEtudiant()->getNom(),
                'niveau'=> $p->getEtudiant()->getNiveau()->getCode(),
            ],
            'montant'           => $p->getMontant(),
            'methodePaiement'   => $p->getMethodePaiement(),
            'referencePaiement' => $p->getReferencePaiement(),
            'numeroCheque'      => $p->getNumeroCheque(),
            'notes'             => $p->getNotes(),
            'dateVersement'     => $p->getDateVersement()->format('Y-m-d'),
            'enregistrePar'     => $p->getEnregistrePar()->getNom() . ' ' . $p->getEnregistrePar()->getPrenom(),
            'createdAt'         => $p->getCreatedAt()->format('Y-m-d H:i:s'),
        ];
    }
}