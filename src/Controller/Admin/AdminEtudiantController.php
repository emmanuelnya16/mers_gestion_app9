<?php

namespace App\Controller\Admin;

use App\Entity\Etudiant;
use App\Repository\EtudiantRepository;
use App\Service\ApiResponseService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin/etudiants')]
class AdminEtudiantController extends AbstractController
{
    public function __construct(
        private ApiResponseService $api,
        private EtudiantRepository $etudiantRepo,
    ) {}

    // ── GET /api/admin/etudiants ──────────────────────────────
    // Vue globale de TOUS les étudiants (tous centres confondus)
    #[Route('', name: 'admin_etudiants_list', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $qb = $this->etudiantRepo->createQueryBuilder('e')
            ->leftJoin('e.niveau', 'n')
            ->leftJoin('e.salle', 's')
            ->leftJoin('e.centre', 'c')
            ->addSelect('n', 's', 'c')
            ->orderBy('e.createdAt', 'DESC');

        // Filtre par niveau (code)
        if ($niveauCode = $request->query->get('niveauCode')) {
            $qb->andWhere('n.code = :niveauCode')
               ->setParameter('niveauCode', strtoupper($niveauCode));
        }

        // Filtre par statut paiement
        if ($statut = $request->query->get('statutPaiement')) {
            $qb->andWhere('e.statutPaiement = :statut')
               ->setParameter('statut', $statut);
        }

        // Filtre par centre
        if ($centreId = $request->query->get('centreId')) {
            $qb->andWhere('e.centre = :centreId')
               ->setParameter('centreId', $centreId);
        }

        // Filtre par statut étudiant
        if ($statutEtudiant = $request->query->get('statut')) {
            $qb->andWhere('e.statut = :statutEtudiant')
               ->setParameter('statutEtudiant', $statutEtudiant);
        }

        // Filtre vorbereitung
        if ($request->query->has('vorbereitung')) {
            $qb->andWhere('e.estVorbereitung = :vorb')
               ->setParameter('vorb', filter_var($request->query->get('vorbereitung'), FILTER_VALIDATE_BOOLEAN));
        }

        // Recherche par nom
        if ($search = $request->query->get('search')) {
            $qb->andWhere('e.nom LIKE :search OR e.telephone LIKE :search')
               ->setParameter('search', '%' . $search . '%');
        }

        $etudiants = $qb->getQuery()->getResult();

        $totalRestant = array_reduce(
            $etudiants,
            fn ($carry, Etudiant $e) => $carry + (float) $e->getMontantRestant(),
            0
        );

        $data = array_map(fn (Etudiant $e) => $this->format($e), $etudiants);

        return $this->api->success([
            'etudiants'      => $data,
            'total'          => count($data),
            'totalRestant'   => $totalRestant,
        ]);
    }

    private function format(Etudiant $e): array
    {
        return [
            'id'                    => $e->getId(),
            'nom'                   => $e->getNom(),
            'dateNaissance'         => $e->getDateNaissance()->format('Y-m-d'),
            'telephone'             => $e->getTelephone(),
            'email'                 => $e->getEmail(),
            'nomRepresentant'       => $e->getNomRepresentant(),
            'telephoneRepresentant' => $e->getTelephoneRepresentant(),
            'centre'                => [
                'id'  => $e->getCentre()->getId(),
                'nom' => $e->getCentre()->getNom(),
            ],
            'niveau' => [
                'id'      => $e->getNiveau()->getId(),
                'code'    => $e->getNiveau()->getCode(),
                'libelle' => $e->getNiveau()->getLibelle(),
            ],
            'salle' => $e->getSalle() ? [
                'id'  => $e->getSalle()->getId(),
                'nom' => $e->getSalle()->getNom(),
            ] : null,
            'estVorbereitung'   => $e->isEstVorbereitung(),
            'statut'            => $e->getStatut(),
            'statutPaiement'    => $e->getStatutPaiement(),
            'montantNiveau'     => $e->getMontantNiveau(),
            'montantNet'        => $e->getMontantNet(),
            'montantAvance'     => $e->getMontantAvance(),
            'montantRestant'    => $e->getMontantRestant(),
            'hasReduction'      => $e->isHasReduction(),
            'montantReduction'  => $e->getMontantReduction(),
            'methodePaiement'   => $e->getMethodePaiement(),
            'nombreTranches'    => $e->getNombreTranches(),
            'dateInscription'   => $e->getDateInscription()->format('Y-m-d'),
            'createdAt'         => $e->getCreatedAt()->format('Y-m-d H:i:s'),
        ];
    }
}
