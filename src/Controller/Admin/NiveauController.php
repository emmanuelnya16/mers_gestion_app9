<?php

namespace App\Controller\Admin;

use App\Entity\Niveau;
use App\Repository\NiveauRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin/niveaux')]
class NiveauController extends AbstractController
{
    public function __construct(
        private ApiResponseService $api,
        private NiveauRepository $niveauRepo,
        private EntityManagerInterface $em,
    ) {}

    // ── GET /api/admin/niveaux ────────────────────────────────
    #[Route('', name: 'admin_niveaux_list', methods: ['GET'])]
    public function index(): JsonResponse
    {
        $niveaux = $this->niveauRepo->findAll();

        $data = array_map(fn(Niveau $n) => $this->formatNiveau($n), $niveaux);

        return $this->api->success($data);
    }

    // ── GET /api/admin/niveaux/actifs ─────────────────────────
    // Endpoint public pour les centres (utilisé dans le formulaire d'inscription)
    #[Route('/actifs', name: 'niveaux_actifs', methods: ['GET'])]
    public function actifs(): JsonResponse
    {
        $niveaux = $this->niveauRepo->findAllActifs();

        $data = array_map(fn(Niveau $n) => $this->formatNiveau($n), $niveaux);

        return $this->api->success($data);
    }

    // ── GET /api/admin/niveaux/{id} ───────────────────────────
    #[Route('/{id}', name: 'admin_niveaux_show', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $niveau = $this->niveauRepo->find($id);

        if (!$niveau) {
            return $this->api->notFound('Niveau introuvable');
        }

        return $this->api->success($this->formatNiveau($niveau));
    }

    // ── POST /api/admin/niveaux ───────────────────────────────
    #[Route('', name: 'admin_niveaux_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        // Validation champs obligatoires
        if (empty($data['code'])) {
            return $this->api->error('Le code du niveau est obligatoire (A1, A2, B1, B2, C1)');
        }

        if (empty($data['montant'])) {
            return $this->api->error('Le montant est obligatoire');
        }

        if (empty($data['duree'])) {
            return $this->api->error('La durée est obligatoire');
        }

        // Vérifier que le code est valide
        $codesValides = ['A1', 'A2', 'B1', 'B2', 'C1'];
        if (!in_array(strtoupper($data['code']), $codesValides)) {
            return $this->api->error('Code invalide. Valeurs acceptées : A1, A2, B1, B2, C1');
        }

        // Vérifier que le code n'existe pas déjà
        if ($this->niveauRepo->codeExiste($data['code'])) {
            return $this->api->error('Un niveau ' . strtoupper($data['code']) . ' existe déjà');
        }

        // Vérifier que le montant est positif
        if ((float)$data['montant'] <= 0) {
            return $this->api->error('Le montant doit être supérieur à 0');
        }

        $niveau = new Niveau();
        $niveau->setCode($data['code']);
        $niveau->setMontant($data['montant']);
        $niveau->setDuree($data['duree']);
        $niveau->setLibelle(
            $data['libelle'] ?? $this->genererLibelle($data['code'])
        );
        $niveau->setDescription($data['description'] ?? null);

        $this->em->persist($niveau);
        $this->em->flush();

        return $this->api->success(
            $this->formatNiveau($niveau),
            'Niveau créé avec succès',
            201
        );
    }

    // ── PUT /api/admin/niveaux/{id} ───────────────────────────
    #[Route('/{id}', name: 'admin_niveaux_update', methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $niveau = $this->niveauRepo->find($id);

        if (!$niveau) {
            return $this->api->notFound('Niveau introuvable');
        }

        $data = json_decode($request->getContent(), true);

        // Le code ne peut pas être modifié s'il a des étudiants
        if (!empty($data['code']) && $data['code'] !== $niveau->getCode()) {
            if ($niveau->getEtudiants()->count() > 0) {
                return $this->api->error(
                    'Impossible de modifier le code : ce niveau a des étudiants inscrits'
                );
            }

            if ($this->niveauRepo->codeExiste($data['code'], $id)) {
                return $this->api->error(
                    'Un niveau ' . strtoupper($data['code']) . ' existe déjà'
                );
            }

            $niveau->setCode($data['code']);
        }

        if (!empty($data['montant'])) {
            if ((float)$data['montant'] <= 0) {
                return $this->api->error('Le montant doit être supérieur à 0');
            }
            $niveau->setMontant($data['montant']);
        }

        if (!empty($data['duree']))       $niveau->setDuree($data['duree']);
        if (!empty($data['libelle']))     $niveau->setLibelle($data['libelle']);
        if (isset($data['description']))  $niveau->setDescription($data['description']);

        $this->em->flush();

        return $this->api->success(
            $this->formatNiveau($niveau),
            'Niveau mis à jour'
        );
    }

    // ── PATCH /api/admin/niveaux/{id}/statut ──────────────────
    #[Route('/{id}/statut', name: 'admin_niveaux_statut', methods: ['PATCH'])]
    public function toggleStatut(int $id): JsonResponse
    {
        $niveau = $this->niveauRepo->find($id);

        if (!$niveau) {
            return $this->api->notFound('Niveau introuvable');
        }

        // Bloquer la désactivation si des étudiants actifs sont sur ce niveau
        if ($niveau->isActif() && $niveau->getEtudiants()->count() > 0) {
            return $this->api->error(
                'Impossible de désactiver ce niveau : ' .
                $niveau->getEtudiants()->count() .
                ' étudiant(s) y sont actuellement inscrits'
            );
        }

        $nouveauStatut = $niveau->isActif() ? 'inactif' : 'actif';
        $niveau->setStatut($nouveauStatut);
        $this->em->flush();

        return $this->api->success(
            ['statut' => $nouveauStatut],
            'Statut mis à jour : ' . $nouveauStatut
        );
    }

    // ── DELETE /api/admin/niveaux/{id} ────────────────────────
    #[Route('/{id}', name: 'admin_niveaux_delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $niveau = $this->niveauRepo->find($id);

        if (!$niveau) {
            return $this->api->notFound('Niveau introuvable');
        }

        // Bloquer si des étudiants sont liés à ce niveau
        if ($niveau->getEtudiants()->count() > 0) {
            return $this->api->error(
                'Impossible de supprimer ce niveau : ' .
                $niveau->getEtudiants()->count() .
                ' étudiant(s) y sont rattachés'
            );
        }

        $this->em->remove($niveau);
        $this->em->flush();

        return $this->api->success(null, 'Niveau supprimé');
    }

    // ── Helpers ───────────────────────────────────────────────

    private function formatNiveau(Niveau $niveau): array
    {
        return [
            'id'          => $niveau->getId(),
            'code'        => $niveau->getCode(),
            'libelle'     => $niveau->getLibelle(),
            'montant'     => $niveau->getMontant(),
            'montantFormate' => $niveau->getMontantFormate(),
            'duree'       => $niveau->getDuree(),
            'description' => $niveau->getDescription(),
            'statut'      => $niveau->getStatut(),
            'nbEtudiants' => $niveau->getEtudiants()->count(),
            'createdAt'   => $niveau->getCreatedAt()->format('Y-m-d H:i:s'),
            'updatedAt'   => $niveau->getUpdatedAt()->format('Y-m-d H:i:s'),
        ];
    }

    private function genererLibelle(string $code): string
    {
        $libelles = [
            'A1' => 'Niveau A1 — Débutant',
            'A2' => 'Niveau A2 — Élémentaire',
            'B1' => 'Niveau B1 — Intermédiaire',
            'B2' => 'Niveau B2 — Avancé',
            'C1' => 'Niveau C1 — Confirmé',
        ];

        return $libelles[strtoupper($code)] ?? 'Niveau ' . strtoupper($code);
    }
}