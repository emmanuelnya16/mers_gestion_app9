<?php

namespace App\Controller\Centre;

use App\Entity\SortieCaisse;
use App\Repository\SortieCaisseRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/centre/sorties')]
class SortieController extends AbstractController
{
    public function __construct(
        private ApiResponseService     $api,
        private SortieCaisseRepository $sortieRepo,
        private EntityManagerInterface $em,
    ) {}

    // ── GET /api/centre/sorties ───────────────────────────────
    #[Route('', name: 'centre_sorties_list', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        if (!$centre) {
            return $this->api->forbidden('Aucun centre associé à votre compte');
        }

        $qb = $this->sortieRepo->createQueryBuilder('s')
            ->where('s.centre = :centre')
            ->setParameter('centre', $centre)
            ->orderBy('s.dateSortie', 'DESC');

        // Filtre par date début
        if ($dateDebut = $request->query->get('dateDebut')) {
            $qb->andWhere('s.dateSortie >= :dateDebut')
               ->setParameter('dateDebut', new \DateTime($dateDebut));
        }

        // Filtre par date fin
        if ($dateFin = $request->query->get('dateFin')) {
            $qb->andWhere('s.dateSortie <= :dateFin')
               ->setParameter('dateFin', new \DateTime($dateFin));
        }

        $sorties = $qb->getQuery()->getResult();

        // Calcul des statistiques
        $totalMontant = array_reduce(
            $sorties,
            fn($carry, SortieCaisse $s) => $carry + (float)$s->getMontant(),
            0
        );

        $moyenneMontant = count($sorties) > 0
            ? round($totalMontant / count($sorties), 2)
            : 0;

        return $this->api->success([
            'sorties'        => array_map(fn(SortieCaisse $s) => $this->formatSortie($s), $sorties),
            'totalMontant'   => $totalMontant,
            'moyenneMontant' => $moyenneMontant,
            'nombreSorties'  => count($sorties),
        ]);
    }

    // ── GET /api/centre/sorties/{id} ──────────────────────────
    #[Route('/{id}', name: 'centre_sorties_show', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $sortie = $this->getSortieDuCentre($id);
        if ($sortie instanceof JsonResponse) return $sortie;

        return $this->api->success($this->formatSortie($sortie));
    }

    // ── POST /api/centre/sorties ──────────────────────────────
    #[Route('', name: 'centre_sorties_create', methods: ['POST'])]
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
        if (empty($data['motif'])) {
            return $this->api->error('Le motif est obligatoire');
        }

        if (empty($data['montant']) || (float)$data['montant'] <= 0) {
            return $this->api->error('Le montant doit être supérieur à 0');
        }

        if (empty($data['personneApayer'])) {
            return $this->api->error('La personne à payer est obligatoire');
        }

        // ── Création ──────────────────────────────────────────
        $sortie = new SortieCaisse();
        $sortie->setCentre($centre);
        $sortie->setDeclarePar($user);
        $sortie->setMotif($data['motif']);
        $sortie->setMontant((string)(float)$data['montant']);
        $sortie->setDateSortie(
            !empty($data['dateSortie'])
                ? new \DateTime($data['dateSortie'])
                : new \DateTime()
        );
        $sortie->setPersonneApayer($data['personneApayer']);

        $this->em->persist($sortie);
        $this->em->flush();

        return $this->api->success(
            $this->formatSortie($sortie),
            'Sortie de caisse enregistrée',
            201
        );
    }

    // ── PUT /api/centre/sorties/{id} ──────────────────────────
    #[Route('/{id}', name: 'centre_sorties_update', methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $sortie = $this->getSortieDuCentre($id);
        if ($sortie instanceof JsonResponse) return $sortie;

        /** @var \App\Entity\User $user */
        $user = $this->getUser();

        // Seul celui qui a déclaré peut modifier
        if ($sortie->getDeclarePar()->getId() !== $user->getId()) {
            return $this->api->forbidden('Vous ne pouvez modifier que vos propres déclarations');
        }

        $data = json_decode($request->getContent(), true);

        if (!empty($data['motif']))   $sortie->setMotif($data['motif']);
        if (!empty($data['personneApayer']))   $sortie->setPersonneApayer($data['personneApayer']);

        if (!empty($data['montant'])) {
            if ((float)$data['montant'] <= 0) {
                return $this->api->error('Le montant doit être supérieur à 0');
            }
            $sortie->setMontant((string)(float)$data['montant']);
        }

        if (!empty($data['dateSortie'])) {
            $sortie->setDateSortie(new \DateTime($data['dateSortie']));
        }

        $this->em->flush();

        return $this->api->success(
            $this->formatSortie($sortie),
            'Sortie mise à jour'
        );
    }

    // ── DELETE /api/centre/sorties/{id} ───────────────────────
    #[Route('/{id}', name: 'centre_sorties_delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $sortie = $this->getSortieDuCentre($id);
        if ($sortie instanceof JsonResponse) return $sortie;

        /** @var \App\Entity\User $user */
        $user = $this->getUser();

        // Seul celui qui a déclaré peut supprimer
        if ($sortie->getDeclarePar()->getId() !== $user->getId()) {
            return $this->api->forbidden('Vous ne pouvez supprimer que vos propres déclarations');
        }

        $this->em->remove($sortie);
        $this->em->flush();

        return $this->api->success(null, 'Sortie supprimée');
    }

    // ── Helpers ───────────────────────────────────────────────

    private function getSortieDuCentre(int $id): SortieCaisse|JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        if (!$centre) {
            return $this->api->forbidden('Aucun centre associé à votre compte');
        }

        $sortie = $this->sortieRepo->find($id);

        if (!$sortie) {
            return $this->api->notFound('Sortie introuvable');
        }

        if ($sortie->getCentre()->getId() !== $centre->getId()) {
            return $this->api->forbidden('Cette sortie n\'appartient pas à votre centre');
        }

        return $sortie;
    }

    private function formatSortie(SortieCaisse $s): array
    {
        return [
            'id'             => $s->getId(),
            'motif'          => $s->getMotif(),
            'montant'        => $s->getMontant(),
            'dateSortie'     => $s->getDateSortie()->format('Y-m-d'),
            'personneApayer' => $s->getPersonneApayer(),
            'declarePar'     => [
                'id'     => $s->getDeclarePar()->getId(),
                'nom'    => $s->getDeclarePar()->getNom(),
                'prenom' => $s->getDeclarePar()->getPrenom(),
            ],
            'createdAt'      => $s->getCreatedAt()->format('Y-m-d H:i:s'),
        ];
    }
}