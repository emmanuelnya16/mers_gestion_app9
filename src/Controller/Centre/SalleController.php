<?php

namespace App\Controller\Centre;

use App\Entity\Salle;
use App\Repository\SalleRepository;
use App\Repository\NiveauRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/centre/salles')]
class SalleController extends AbstractController
{
    public function __construct(
        private ApiResponseService     $api,
        private SalleRepository        $salleRepo,
        private NiveauRepository       $niveauRepo,
        private EntityManagerInterface $em,
    ) {}

    // ── GET /api/centre/salles ────────────────────────────────
    #[Route('', name: 'centre_salles_list', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        if ($user->getRole() === 'admin') {
            $centreId = $request->query->get('centreId');
            if ($centreId) {
                $salles = $this->salleRepo->findBy(
                    ['centre' => $centreId],
                    ['nom' => 'ASC']
                );
            } else {
                $salles = $this->salleRepo->findBy(
                    [],
                    ['nom' => 'ASC']
                );
            }
        } else {
            if (!$centre) {
                return $this->api->forbidden('Aucun centre associé à votre compte');
            }

            $salles = $this->salleRepo->findBy(
                ['centre' => $centre],
                ['nom' => 'ASC']
            );
        }

        $data = array_map(fn(Salle $s) => $this->formatSalle($s), $salles);

        return $this->api->success($data);
    }

    // ── GET /api/centre/salles/{id} ───────────────────────────
    #[Route('/{id}', name: 'centre_salles_show', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $salle = $this->getSalleDuCentre($id);
        if ($salle instanceof JsonResponse) return $salle;

        // Inclure la liste des étudiants de la salle
        $etudiants = array_map(fn($e) => [
            'id'             => $e->getId(),
            'nom'            => $e->getNom(),
            'niveau'         => $e->getNiveau()->getCode(),
            'statutPaiement' => $e->getStatutPaiement(),
            'statut'         => $e->getStatut(),
        ], $salle->getEtudiants()->filter(
            fn($e) => $e->isActif()
        )->toArray());

        $data              = $this->formatSalle($salle);
        $data['etudiants'] = $etudiants;

        return $this->api->success($data);
    }

    // ── POST /api/centre/salles ───────────────────────────────
    #[Route('', name: 'centre_salles_create', methods: ['POST'])]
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
        if (empty($data['nom'])) {
            return $this->api->error('Le nom de la salle est obligatoire');
        }

        if (empty($data['capaciteMax']) || (int)$data['capaciteMax'] <= 0) {
            return $this->api->error('La capacité maximale est obligatoire et doit être supérieure à 0');
        }

        // Vérifier qu'une salle avec ce nom n'existe pas déjà dans ce centre
        $existing = $this->salleRepo->findOneBy([
            'centre' => $centre,
            'nom'    => $data['nom'],
        ]);

        if ($existing) {
            return $this->api->error('Une salle avec ce nom existe déjà dans votre centre');
        }

        // ── Création ──────────────────────────────────────────
        $salle = new Salle();
        $salle->setCentre($centre);
        $salle->setNom($data['nom']);
        $salle->setCapaciteMax((int)$data['capaciteMax']);
        $salle->setJoursCours($data['joursCours'] ?? null);
        $salle->setDescription($data['description'] ?? null);

        if (!empty($data['heureDebut'])) {
            $salle->setHeureDebut(
                \DateTime::createFromFormat('H:i', $data['heureDebut']) ?: null
            );
        }

        if (!empty($data['heureFin'])) {
            $salle->setHeureFin(
                \DateTime::createFromFormat('H:i', $data['heureFin']) ?: null
            );
        }

        $this->em->persist($salle);
        $this->em->flush();

        return $this->api->success(
            $this->formatSalle($salle),
            'Salle créée avec succès',
            201
        );
    }

    // ── PUT /api/centre/salles/{id} ───────────────────────────
    #[Route('/{id}', name: 'centre_salles_update', methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $salle = $this->getSalleDuCentre($id);
        if ($salle instanceof JsonResponse) return $salle;

        $data = json_decode($request->getContent(), true);

        if (!empty($data['nom'])) {
            // Vérifier unicité du nouveau nom
            /** @var \App\Entity\User $user */
            $user    = $this->getUser();
            $existing = $this->salleRepo->findOneBy([
                'centre' => $user->getCentre(),
                'nom'    => $data['nom'],
            ]);
            if ($existing && $existing->getId() !== $salle->getId()) {
                return $this->api->error('Une salle avec ce nom existe déjà dans votre centre');
            }
            $salle->setNom($data['nom']);
        }

        if (!empty($data['capaciteMax'])) {
            if ((int)$data['capaciteMax'] < $salle->getNbEtudiantsActifs()) {
                return $this->api->error(
                    'La capacité ne peut pas être inférieure au nombre d\'étudiants actuels (' .
                    $salle->getNbEtudiantsActifs() . ')'
                );
            }
            $salle->setCapaciteMax((int)$data['capaciteMax']);
        }

        if (isset($data['joursCours']))  $salle->setJoursCours($data['joursCours']);
        if (isset($data['description'])) $salle->setDescription($data['description']);

        if (!empty($data['heureDebut'])) {
            $salle->setHeureDebut(
                \DateTime::createFromFormat('H:i', $data['heureDebut']) ?: null
            );
        }

        if (!empty($data['heureFin'])) {
            $salle->setHeureFin(
                \DateTime::createFromFormat('H:i', $data['heureFin']) ?: null
            );
        }

        $this->em->flush();

        return $this->api->success(
            $this->formatSalle($salle),
            'Salle mise à jour'
        );
    }

    // ── PATCH /api/centre/salles/{id}/statut ──────────────────
    #[Route('/{id}/statut', name: 'centre_salles_statut', methods: ['PATCH'])]
    public function toggleStatut(int $id): JsonResponse
    {
        $salle = $this->getSalleDuCentre($id);
        if ($salle instanceof JsonResponse) return $salle;

        // Bloquer si des étudiants actifs sont dans la salle
        if ($salle->isActif() && $salle->getNbEtudiantsActifs() > 0) {
            return $this->api->error(
                'Impossible de désactiver cette salle : ' .
                $salle->getNbEtudiantsActifs() .
                ' étudiant(s) y sont affectés'
            );
        }

        $nouveauStatut = $salle->isActif() ? 'inactive' : 'active';
        $salle->setStatut($nouveauStatut);
        $this->em->flush();

        return $this->api->success(
            ['statut' => $nouveauStatut],
            'Statut mis à jour : ' . $nouveauStatut
        );
    }

    // ── DELETE /api/centre/salles/{id} ────────────────────────
    #[Route('/{id}', name: 'centre_salles_delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $salle = $this->getSalleDuCentre($id);
        if ($salle instanceof JsonResponse) return $salle;

        if ($salle->getNbEtudiantsActifs() > 0) {
            return $this->api->error(
                'Impossible de supprimer cette salle : ' .
                $salle->getNbEtudiantsActifs() .
                ' étudiant(s) y sont affectés. Déplacez-les d\'abord.'
            );
        }

        $this->em->remove($salle);
        $this->em->flush();

        return $this->api->success(null, 'Salle supprimée');
    }

    // ── Helpers ───────────────────────────────────────────────

    private function getSalleDuCentre(int $id): Salle|JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        if (!$centre) {
            return $this->api->forbidden('Aucun centre associé à votre compte');
        }

        $salle = $this->salleRepo->find($id);

        if (!$salle) {
            return $this->api->notFound('Salle introuvable');
        }

        if ($salle->getCentre()->getId() !== $centre->getId()) {
            return $this->api->forbidden('Cette salle n\'appartient pas à votre centre');
        }

        return $salle;
    }

    private function formatSalle(Salle $salle): array
    {
        $tauxOccupation = $salle->getTauxOccupation();

        return [
            'id'              => $salle->getId(),
            'nom'             => $salle->getNom(),
            'capaciteMax'     => $salle->getCapaciteMax(),
            'nbEtudiantsActifs' => $salle->getNbEtudiantsActifs(),
            'tauxOccupation'  => $tauxOccupation,
            'enSurcharge'     => $salle->isEnSurcharge(),
            'alerteOccupation' => $tauxOccupation > 85
                ? 'surcharge'
                : ($tauxOccupation > 70 ? 'attention' : 'normal'),
            'joursCours'      => $salle->getJoursCours(),
            'heureDebut'      => $salle->getHeureDebut()?->format('H:i'),
            'heureFin'        => $salle->getHeureFin()?->format('H:i'),
            'description'     => $salle->getDescription(),
            'statut'          => $salle->getStatut(),
            'centreId'        => $salle->getCentre()->getId(),
            'centreNom'       => $salle->getCentre()->getNom(),
            'createdAt'       => $salle->getCreatedAt()->format('Y-m-d H:i:s'),
        ];
    }
}