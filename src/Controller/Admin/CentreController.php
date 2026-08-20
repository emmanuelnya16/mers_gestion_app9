<?php

namespace App\Controller\Admin;

use App\Entity\Centre;
use App\Entity\User;
use App\Repository\CentreRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/admin/centres')]
class CentreController extends AbstractController
{
    public function __construct(
        private ApiResponseService $api,
        private CentreRepository $centreRepo,
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hasher,
        private ValidatorInterface $validator,
    ) {}

    // ── GET /api/admin/centres ────────────────────────────────
    #[Route('', name: 'admin_centres_list', methods: ['GET'])]
    public function index(): JsonResponse
    {
        $centres = $this->centreRepo->findAll();

        $data = array_map(fn(Centre $c) => $this->formatCentre($c), $centres);

        return $this->api->success($data);
    }

    // ── POST /api/admin/centres ───────────────────────────────
    #[Route('', name: 'admin_centres_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        // Validation des champs obligatoires
        if (empty($data['nom']) || empty($data['ville'])) {
            return $this->api->error('Le nom et la ville sont obligatoires');
        }

        if (empty($data['emailResponsable'])) {
            return $this->api->error('L\'email du responsable est obligatoire');
        }

        // Vérifier que l'email n'existe pas déjà
        $existingUser = $this->em->getRepository(User::class)
            ->findOneBy(['email' => $data['emailResponsable']]);

        if ($existingUser) {
            return $this->api->error('Cet email est déjà utilisé');
        }

        // Créer le centre
        $centre = new Centre();
        $centre->setNom($data['nom']);
        $centre->setVille($data['ville']);
        $centre->setAdresse($data['adresse'] ?? null);
        $centre->setTelephone($data['telephone'] ?? null);
        $centre->setEmailContact($data['emailContact'] ?? null);

        $this->em->persist($centre);

        // Créer le compte responsable
        $motDePasse = $data['motDePasse'] ?? $this->generatePassword();

        $responsable = new User();
        $responsable->setEmail($data['emailResponsable']);
        $responsable->setNom($data['nomResponsable'] ?? 'Responsable');
        $responsable->setPrenom($data['prenomResponsable'] ?? '');
        $responsable->setRole('centre');
        $responsable->setCentre($centre);
        $responsable->setEstVerifie(true);
        $responsable->setPassword(
            $this->hasher->hashPassword($responsable, $motDePasse)
        );

        $this->em->persist($responsable);
        $this->em->flush();

        return $this->api->success([
            'centre'      => $this->formatCentre($centre),
            'responsable' => [
                'email'     => $responsable->getEmail(),
                'motDePasse' => $motDePasse,
            ],
        ], 'Centre créé avec succès', 201);
    }

    // ── GET /api/admin/centres/{id} ───────────────────────────
    #[Route('/{id}', name: 'admin_centres_show', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $centre = $this->centreRepo->find($id);

        if (!$centre) {
            return $this->api->notFound('Centre introuvable');
        }

        return $this->api->success($this->formatCentre($centre));
    }

    // ── PUT /api/admin/centres/{id} ───────────────────────────
    #[Route('/{id}', name: 'admin_centres_update', methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $centre = $this->centreRepo->find($id);

        if (!$centre) {
            return $this->api->notFound('Centre introuvable');
        }

        $data = json_decode($request->getContent(), true);

        if (!empty($data['nom']))    $centre->setNom($data['nom']);
        if (!empty($data['ville']))  $centre->setVille($data['ville']);
        if (isset($data['adresse'])) $centre->setAdresse($data['adresse']);
        if (isset($data['telephone'])) $centre->setTelephone($data['telephone']);
        if (isset($data['emailContact'])) $centre->setEmailContact($data['emailContact']);

        $this->em->flush();

        return $this->api->success($this->formatCentre($centre), 'Centre mis à jour');
    }

    // ── PATCH /api/admin/centres/{id}/statut ──────────────────
    #[Route('/{id}/statut', name: 'admin_centres_statut', methods: ['PATCH'])]
    public function toggleStatut(int $id): JsonResponse
    {
        $centre = $this->centreRepo->find($id);

        if (!$centre) {
            return $this->api->notFound('Centre introuvable');
        }

        $nouveauStatut = $centre->getStatut() === 'actif' ? 'inactif' : 'actif';
        $centre->setStatut($nouveauStatut);
        $this->em->flush();

        return $this->api->success(
            ['statut' => $nouveauStatut],
            'Statut mis à jour : ' . $nouveauStatut
        );
    }

    // ── DELETE /api/admin/centres/{id} ────────────────────────
    #[Route('/{id}', name: 'admin_centres_delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $centre = $this->centreRepo->find($id);

        if (!$centre) {
            return $this->api->notFound('Centre introuvable');
        }

        $this->em->remove($centre);
        $this->em->flush();

        return $this->api->success(null, 'Centre supprimé');
    }

    // ── GET /api/admin/centres/{id}/stats ──────────────────────
    #[Route('/{id}/stats', name: 'admin_centres_stats', methods: ['GET'])]
    public function getStats(int $id): JsonResponse
    {
        $centre = $this->centreRepo->find($id);
        if (!$centre) {
            return $this->api->notFound('Centre introuvable');
        }

        // 1. Student stats
        $etudiants = $this->em->getRepository(\App\Entity\Etudiant::class)->findBy(['centre' => $centre]);
        $studentCount = count($etudiants);
        
        $totalRevenue = 0.0;
        foreach ($etudiants as $etudiant) {
            $totalRevenue += (float)$etudiant->getMontantAvance();
        }

        // 2. Classrooms (Salles) stats
        $salles = $this->em->getRepository(\App\Entity\Salle::class)->findBy(['centre' => $centre]);
        $roomsData = [];
        foreach ($salles as $salle) {
            $activeStudents = $this->em->getRepository(\App\Entity\Etudiant::class)->count([
                'centre' => $centre,
                'salle' => $salle,
                'statut' => 'actif'
            ]);
            $capacity = $salle->getCapaciteMax() ?: 1;
            $load = round(($activeStudents / $capacity) * 100);
            
            $roomsData[] = [
                'name' => $salle->getNom(),
                'load' => min(100, max(0, $load)),
                'classes' => 1,
                'studentCount' => $activeStudents,
                'capacity' => $salle->getCapaciteMax(),
            ];
        }

        // 3. Expense stats (Sorties)
        $sorties = $this->em->getRepository(\App\Entity\SortieCaisse::class)->findBy(['centre' => $centre]);
        $totalSorties = 0.0;
        $sortiesData = [];
        
        foreach ($sorties as $sortie) {
            $totalSorties += (float)$sortie->getMontant();
            $sortiesData[] = [
                'id' => $sortie->getId(),
                'reason' => $sortie->getMotif(),
                'amount' => (float)$sortie->getMontant(),
                'personneApayer' => $sortie->getPersonneApayer(),
                'date' => $sortie->getDateSortie()->format('Y-m-d'),
                'declarePar' => $sortie->getDeclarePar() ? $sortie->getDeclarePar()->getNom() : 'Système'
            ];
        }

        // 4. Level progress
        $levelsProgress = [];
        $levels = $this->em->getRepository(\App\Entity\Niveau::class)->findBy(['statut' => 'actif']);
        foreach ($levels as $lvl) {
            $count = $this->em->getRepository(\App\Entity\Etudiant::class)->count([
                'centre' => $centre,
                'niveau' => $lvl
            ]);
            $percent = $studentCount > 0 ? round(($count / $studentCount) * 100) : 0;
            $levelsProgress[] = [
                'code' => $lvl->getCode(),
                'libelle' => $lvl->getLibelle(),
                'count' => $count,
                'percent' => $percent
            ];
        }

        // Find manager
        $manager = $this->em->getRepository(User::class)->findOneBy(['centre' => $centre, 'role' => 'centre']);

        return $this->api->success([
            'id' => $centre->getId(),
            'name' => $centre->getNom(),
            'location' => $centre->getVille(),
            'managerName' => $manager ? ($manager->getPrenom() . ' ' . $manager->getNom()) : 'Non assigné',
            'studentCount' => $studentCount,
            'totalRevenue' => $totalRevenue,
            'totalSorties' => $totalSorties,
            'sorties' => $sortiesData,
            'rooms' => $roomsData,
            'levelsProgress' => $levelsProgress
        ]);
    }

    // ── Helpers ───────────────────────────────────────────────

    private function formatCentre(Centre $centre): array
    {
        return [
            'id'           => $centre->getId(),
            'nom'          => $centre->getNom(),
            'ville'        => $centre->getVille(),
            'adresse'      => $centre->getAdresse(),
            'telephone'    => $centre->getTelephone(),
            'emailContact' => $centre->getEmailContact(),
            'statut'       => $centre->getStatut(),
            'createdAt'    => $centre->getCreatedAt()->format('Y-m-d H:i:s'),
        ];
    }

    private function generatePassword(): string
    {
        return 'Mers@' . strtoupper(substr(uniqid(), -5));
    }
}