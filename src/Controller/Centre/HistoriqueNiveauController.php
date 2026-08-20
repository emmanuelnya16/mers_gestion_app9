<?php

namespace App\Controller\Centre;

use App\Entity\HistoriqueNiveau;
use App\Repository\EtudiantRepository;
use App\Repository\HistoriqueNiveauRepository;
use App\Repository\NiveauRepository;
use App\Service\ApiResponseService;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/centre/historique-niveaux')]
class HistoriqueNiveauController extends AbstractController
{
    public function __construct(
        private ApiResponseService        $api,
        private HistoriqueNiveauRepository $historiqueRepo,
        private EtudiantRepository        $etudiantRepo,
        private NiveauRepository          $niveauRepo,
        private EntityManagerInterface    $em,
        private NotificationService       $notificationService,
    ) {}

    // ── GET /api/centre/historique-niveaux/etudiant/{id} ──────
    // Historique complet des niveaux d'un étudiant
    #[Route('/etudiant/{id}', name: 'centre_historique_etudiant', methods: ['GET'])]
    public function byEtudiant(int $id): JsonResponse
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

        if ($etudiant->getCentre()->getId() !== $centre->getId()) {
            return $this->api->forbidden('Cet étudiant n\'appartient pas à votre centre');
        }

        $historiques = $this->historiqueRepo->findBy(
            ['etudiant' => $etudiant],
            ['createdAt' => 'ASC']
        );

        $data = array_map(
            fn(HistoriqueNiveau $h) => $this->formatHistorique($h),
            $historiques
        );

        return $this->api->success([
            'etudiant' => [
                'id'             => $etudiant->getId(),
                'nom'            => $etudiant->getNom(),
                'niveauActuel'   => [
                    'code'    => $etudiant->getNiveau()->getCode(),
                    'libelle' => $etudiant->getNiveau()->getLibelle(),
                ],
                'statutPaiement' => $etudiant->getStatutPaiement(),
            ],
            'historique'      => $data,
            'nombreChangements' => count($data),
        ]);
    }

    // ── POST /api/centre/historique-niveaux/changer-niveau ────
    // Changer le niveau d'un étudiant
    #[Route('/changer-niveau', name: 'centre_changer_niveau', methods: ['POST'])]
    public function changerNiveau(Request $request): JsonResponse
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

        if (empty($data['nouveauNiveauId'])) {
            return $this->api->error('Le nouveauNiveauId est obligatoire');
        }

        if (empty($data['motif'])) {
            return $this->api->error('Le motif est obligatoire : passage | redoublement | reinscription');
        }

        $motifsValides = ['passage', 'redoublement', 'reinscription'];
        if (!in_array($data['motif'], $motifsValides)) {
            return $this->api->error(
                'Motif invalide. Valeurs acceptées : ' . implode(', ', $motifsValides)
            );
        }

        // ── Récupération des entités ──────────────────────────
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

        $nouveauNiveau = $this->niveauRepo->find($data['nouveauNiveauId']);

        if (!$nouveauNiveau) {
            return $this->api->notFound('Niveau introuvable');
        }

        if (!$nouveauNiveau->isActif()) {
            return $this->api->error('Ce niveau est désactivé');
        }

        // Vérifier que le nouveau niveau est différent de l'actuel
        if ($nouveauNiveau->getId() === $etudiant->getNiveau()->getId()) {
            return $this->api->error(
                'L\'étudiant est déjà au niveau ' . $nouveauNiveau->getCode()
            );
        }

        // ── Avertissement si solde impayé ─────────────────────
        $soldeImpaye = (float)$etudiant->getMontantRestant() > 0;

        // ── Enregistrement de l'historique ────────────────────
        $ancienNiveau = $etudiant->getNiveau();

        $historique = new HistoriqueNiveau();
        $historique->setEtudiant($etudiant);
        $historique->setAncienNiveau($ancienNiveau);
        $historique->setNouveauNiveau($nouveauNiveau);
        $historique->setMotif($data['motif']);
        $historique->setNotes($data['notes'] ?? null);
        $historique->setEnregistrePar($user);

        $this->em->persist($historique);

        // ── Mise à jour de l'étudiant ─────────────────────────
        $etudiant->setNiveau($nouveauNiveau);
        $etudiant->setMontantNiveau($nouveauNiveau->getMontant());
        $etudiant->setHasReduction(false);
        $etudiant->setMontantReduction('0.00');
        $etudiant->setMontantNet($nouveauNiveau->getMontant());
        $etudiant->setMontantAvance('0.00');
        $etudiant->setMontantRestant($nouveauNiveau->getMontant());
        $etudiant->setStatutPaiement('en_cours');
        $etudiant->setNombreTranches(0);

        $this->em->flush();

        return $this->api->success([
            'historique'    => $this->formatHistorique($historique),
            'etudiant'      => [
                'id'             => $etudiant->getId(),
                'nom'            => $etudiant->getNom(),
                'ancienNiveau'   => [
                    'code'    => $ancienNiveau->getCode(),
                    'libelle' => $ancienNiveau->getLibelle(),
                ],
                'nouveauNiveau'  => [
                    'code'    => $nouveauNiveau->getCode(),
                    'libelle' => $nouveauNiveau->getLibelle(),
                    'montant' => $nouveauNiveau->getMontant(),
                ],
                'montantRestant' => $etudiant->getMontantRestant(),
                'statutPaiement' => $etudiant->getStatutPaiement(),
            ],
            'avertissement' => $soldeImpaye
                ? 'Attention : cet étudiant avait un solde impayé de ' .
                  number_format((float)$ancienNiveau->getMontant(), 0, ',', ' ') .
                  ' FCFA sur le niveau ' . $ancienNiveau->getCode() .
                  '. Ce solde a été réinitialisé.'
                : null,
        ], 'Niveau changé : ' . $ancienNiveau->getCode() . ' → ' . $nouveauNiveau->getCode());
    }

    // ── GET /api/centre/historique-niveaux ────────────────────
    // Tous les changements de niveau du centre
    #[Route('', name: 'centre_historique_list', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        if (!$centre) {
            return $this->api->forbidden('Aucun centre associé à votre compte');
        }

        $qb = $this->historiqueRepo->createQueryBuilder('h')
            ->leftJoin('h.etudiant', 'e')
            ->leftJoin('h.ancienNiveau', 'an')
            ->leftJoin('h.nouveauNiveau', 'nn')
            ->leftJoin('h.enregistrePar', 'u')
            ->addSelect('e', 'an', 'nn', 'u')
            ->where('e.centre = :centre')
            ->setParameter('centre', $centre)
            ->orderBy('h.createdAt', 'DESC');

        // Filtre par motif
        if ($motif = $request->query->get('motif')) {
            $qb->andWhere('h.motif = :motif')
               ->setParameter('motif', $motif);
        }

        // Filtre par étudiant
        if ($etudiantId = $request->query->get('etudiantId')) {
            $qb->andWhere('e.id = :etudiantId')
               ->setParameter('etudiantId', $etudiantId);
        }

        // Filtre par nouveau niveau
        if ($niveauId = $request->query->get('niveauId')) {
            $qb->andWhere('nn.id = :niveauId')
               ->setParameter('niveauId', $niveauId);
        }

        $historiques = $qb->getQuery()->getResult();

        $data = array_map(
            fn(HistoriqueNiveau $h) => $this->formatHistorique($h),
            $historiques
        );

        return $this->api->success([
            'historique'        => $data,
            'nombreChangements' => count($data),
        ]);
    }

    // ── Helpers ───────────────────────────────────────────────

    private function formatHistorique(HistoriqueNiveau $h): array
    {
        return [
            'id'            => $h->getId(),
            'etudiant'      => [
                'id'  => $h->getEtudiant()->getId(),
                'nom' => $h->getEtudiant()->getNom(),
            ],
            'ancienNiveau'  => [
                'id'      => $h->getAncienNiveau()->getId(),
                'code'    => $h->getAncienNiveau()->getCode(),
                'libelle' => $h->getAncienNiveau()->getLibelle(),
            ],
            'nouveauNiveau' => [
                'id'      => $h->getNouveauNiveau()->getId(),
                'code'    => $h->getNouveauNiveau()->getCode(),
                'libelle' => $h->getNouveauNiveau()->getLibelle(),
                'montant' => $h->getNouveauNiveau()->getMontant(),
            ],
            'motif'         => $h->getMotif(),
            'motifLibelle'  => $this->getMotifLibelle($h->getMotif()),
            'notes'         => $h->getNotes(),
            'enregistrePar' => [
                'id'     => $h->getEnregistrePar()->getId(),
                'nom'    => $h->getEnregistrePar()->getNom(),
                'prenom' => $h->getEnregistrePar()->getPrenom(),
            ],
            'createdAt'     => $h->getCreatedAt()->format('Y-m-d H:i:s'),
        ];
    }

    private function getMotifLibelle(string $motif): string
    {
        return match($motif) {
            'passage'       => 'Passage au niveau supérieur',
            'redoublement'  => 'Redoublement',
            'reinscription' => 'Réinscription',
            default         => $motif,
        };
    }
}