<?php

namespace App\Controller\Admin;

use App\Entity\Vorbereitung;
use App\Repository\VorbereitungRepository;
use App\Service\ApiResponseService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin/vorbereitung')]
class VorbereitungController extends AbstractController
{
    public function __construct(
        private ApiResponseService     $api,
        private VorbereitungRepository $vorbereitungRepo,
    ) {}

    // ── GET /api/admin/vorbereitung ───────────────────────────
    // Tous les participants de tout le réseau
    #[Route('', name: 'admin_vorbereitung_list', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $filtres = array_filter([
            'centreId'        => $request->query->get('centreId'),
            'examen'          => $request->query->get('examen'),
            'niveauExamen'    => $request->query->get('niveauExamen'),
            'statut'          => $request->query->get('statut'),
        ]);

        $liste = $this->vorbereitungRepo->findAllForAdmin($filtres);
        $stats = $this->vorbereitungRepo->statsParExamenEtNiveau(
            $filtres['centreId'] ?? null
        );

        return $this->api->success([
            'participants' => array_map(fn($v) => $this->formatVorbereitung($v), $liste),
            'total'        => count($liste),
            'stats'        => $this->formatStats($stats),
        ]);
    }

    // ── GET /api/admin/vorbereitung/par-examen ────────────────
    // Vue groupée par examen
    #[Route('/par-examen', name: 'admin_vorbereitung_par_examen', methods: ['GET'])]
    public function parExamen(Request $request): JsonResponse
    {
        $centreId = $request->query->get('centreId');

        $liste = $this->vorbereitungRepo->findAllForAdmin(
            $centreId ? ['centreId' => $centreId] : []
        );

        // Grouper par examen
        $grouped = [];
        foreach ($liste as $v) {
            $key = $v->getExamen();
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'examen'       => $v->getExamen(),
                    'examenLibelle'=> $this->getExamenLibelle($v->getExamen()),
                    'participants' => [],
                    'total'        => 0,
                    'nbReussi'     => 0,
                    'nbEchoue'     => 0,
                    'nbEnPrep'     => 0,
                ];
            }
            $grouped[$key]['participants'][] = $this->formatVorbereitung($v);
            $grouped[$key]['total']++;

            if ($v->getStatut() === 'reussi')         $grouped[$key]['nbReussi']++;
            elseif ($v->getStatut() === 'echoue')     $grouped[$key]['nbEchoue']++;
            elseif ($v->getStatut() === 'en_preparation') $grouped[$key]['nbEnPrep']++;
        }

        return $this->api->success([
            'parExamen' => array_values($grouped),
            'total'     => count($liste),
        ]);
    }

    // ── GET /api/admin/vorbereitung/par-niveau ────────────────
    // Vue groupée par niveau
    #[Route('/par-niveau', name: 'admin_vorbereitung_par_niveau', methods: ['GET'])]
    public function parNiveau(Request $request): JsonResponse
    {
        $centreId = $request->query->get('centreId');

        $liste = $this->vorbereitungRepo->findAllForAdmin(
            $centreId ? ['centreId' => $centreId] : []
        );

        // Grouper par niveau
        $grouped = [];
        foreach ($liste as $v) {
            $key = $v->getNiveauExamen();
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'niveau'       => $v->getNiveauExamen(),
                    'participants' => [],
                    'total'        => 0,
                    'nbReussi'     => 0,
                    'nbEchoue'     => 0,
                ];
            }
            $grouped[$key]['participants'][] = $this->formatVorbereitung($v);
            $grouped[$key]['total']++;

            if ($v->getStatut() === 'reussi') $grouped[$key]['nbReussi']++;
            if ($v->getStatut() === 'echoue') $grouped[$key]['nbEchoue']++;
        }

        // Trier B1 → B2 → C1
        ksort($grouped);

        return $this->api->success([
            'parNiveau' => array_values($grouped),
            'total'     => count($liste),
        ]);
    }

    // ── Helpers ───────────────────────────────────────────────

    private function formatVorbereitung(Vorbereitung $v): array
    {
        return [
            'id'              => $v->getId(),
            'typeParticipant' => $v->getTypeParticipant(),
            'participant'     => [
                'nom'              => $v->getNomParticipant(),
                'centreProvenance' => $v->getCentreProvenance(),
                'etudiantId'       => $v->getEtudiant()?->getId(),
                'niveauEtudiant'   => $v->getEtudiant()?->getNiveau()->getCode(),
            ],
            'examen'          => $v->getExamen(),
            'examenLibelle'   => $this->getExamenLibelle($v->getExamen()),
            'niveauExamen'    => $v->getNiveauExamen(),
            'prix'            => $v->getPrix(),
            'dateExamen'      => $v->getDateExamen()?->format('Y-m-d'),
            'statut'          => $v->getStatut(),
            'centre'          => [
                'id'  => $v->getCentre()->getId(),
                'nom' => $v->getCentre()->getNom(),
            ],
            'createdAt'       => $v->getCreatedAt()->format('Y-m-d H:i:s'),
        ];
    }

    private function formatStats(array $stats): array
    {
        return array_map(fn($s) => [
            'examen'          => $s['examen'],
            'examenLibelle'   => $this->getExamenLibelle($s['examen']),
            'niveauExamen'    => $s['niveauExamen'],
            'total'           => (int)$s['total'],
            'nbReussi'        => (int)$s['nbReussi'],
            'nbEchoue'        => (int)$s['nbEchoue'],
            'nbEnPreparation' => (int)$s['nbEnPreparation'],
            'tauxReussite'    => $s['total'] > 0
                ? round(($s['nbReussi'] / $s['total']) * 100, 1)
                : 0,
            'totalPrix'       => $s['totalPrix'],
        ], $stats);
    }

    private function getExamenLibelle(string $examen): string
    {
        return match($examen) {
            'goethe' => 'Goethe-Zertifikat',
            'ecl'    => 'ECL',
            'telc'   => 'TELC',
            'osd'    => 'ÖSD',
            default  => strtoupper($examen),
        };
    }
}