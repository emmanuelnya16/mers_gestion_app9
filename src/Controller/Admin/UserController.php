<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Repository\CentreRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin/users')]
class UserController extends AbstractController
{
    public function __construct(
        private ApiResponseService $api,
        private UserRepository $userRepo,
        private CentreRepository $centreRepo,
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hasher,
    ) {}

    // ── GET /api/admin/users ──────────────────────────────────
    // Liste tous les utilisateurs (admin + centres)
    #[Route('', name: 'admin_users_list', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $role = $request->query->get('role'); // ?role=admin ou ?role=centre

        $qb = $this->userRepo->createQueryBuilder('u')
            ->leftJoin('u.centre', 'c')
            ->addSelect('c')
            ->orderBy('u.createdAt', 'DESC');

        if ($role) {
            $qb->where('u.role = :role')
               ->setParameter('role', $role);
        }

        $users = $qb->getQuery()->getResult();

        $data = array_map(fn(User $u) => $this->formatUser($u), $users);

        return $this->api->success($data);
    }

    // ── GET /api/admin/users/{id} ─────────────────────────────
    #[Route('/{id}', name: 'admin_users_show', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $user = $this->userRepo->find($id);

        if (!$user) {
            return $this->api->notFound('Utilisateur introuvable');
        }

        return $this->api->success($this->formatUser($user));
    }

    // ── POST /api/admin/users ─────────────────────────────────
    // Créer un utilisateur (admin ou responsable de centre)
    #[Route('', name: 'admin_users_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        // Validation champs obligatoires
        $required = ['email', 'nom', 'prenom', 'role', 'motDePasse'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                return $this->api->error("Le champ '$field' est obligatoire");
            }
        }

        // Vérifier que le rôle est valide
        if (!in_array($data['role'], ['admin', 'centre'])) {
            return $this->api->error('Le rôle doit être admin ou centre');
        }

        // Si rôle centre, le centre_id est obligatoire
        if ($data['role'] === 'centre' && empty($data['centreId'])) {
            return $this->api->error('Le centreId est obligatoire pour un utilisateur de type centre');
        }

        // Vérifier que l'email n'existe pas déjà
        $existing = $this->userRepo->findByEmail($data['email']);
        if ($existing) {
            return $this->api->error('Cet email est déjà utilisé');
        }

        $user = new User();
        $user->setEmail($data['email']);
        $user->setNom($data['nom']);
        $user->setPrenom($data['prenom']);
        $user->setRole($data['role']);
        $user->setStatut('actif');
        $user->setEstVerifie(true);
        $user->setPassword(
            $this->hasher->hashPassword($user, $data['motDePasse'])
        );

        // Associer au centre si rôle centre
        if ($data['role'] === 'centre') {
            $centre = $this->centreRepo->find($data['centreId']);

            if (!$centre) {
                return $this->api->notFound('Centre introuvable');
            }

            if (!$centre->isActif()) {
                return $this->api->error('Ce centre est désactivé');
            }

            $user->setCentre($centre);
        }

        $this->em->persist($user);
        $this->em->flush();

        return $this->api->success(
            $this->formatUser($user),
            'Utilisateur créé avec succès',
            201
        );
    }

    // ── PUT /api/admin/users/{id} ─────────────────────────────
    // Modifier un utilisateur
    #[Route('/{id}', name: 'admin_users_update', methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $user = $this->userRepo->find($id);

        if (!$user) {
            return $this->api->notFound('Utilisateur introuvable');
        }

        $data = json_decode($request->getContent(), true);

        if (!empty($data['nom']))    $user->setNom($data['nom']);
        if (!empty($data['prenom'])) $user->setPrenom($data['prenom']);

        // Changer l'email si fourni et différent
        if (!empty($data['email']) && $data['email'] !== $user->getEmail()) {
            $existing = $this->userRepo->findByEmail($data['email']);
            if ($existing) {
                return $this->api->error('Cet email est déjà utilisé');
            }
            $user->setEmail($data['email']);
        }

        // Changer le centre si fourni (seulement pour les users de type centre)
        if (!empty($data['centreId']) && $user->getRole() === 'centre') {
            $centre = $this->centreRepo->find($data['centreId']);
            if (!$centre) {
                return $this->api->notFound('Centre introuvable');
            }
            $user->setCentre($centre);
        }

        $this->em->flush();

        return $this->api->success(
            $this->formatUser($user),
            'Utilisateur mis à jour'
        );
    }

    // ── PATCH /api/admin/users/{id}/password ──────────────────
    // Réinitialiser le mot de passe
    #[Route('/{id}/password', name: 'admin_users_reset_password', methods: ['PATCH'])]
    public function resetPassword(int $id, Request $request): JsonResponse
    {
        $user = $this->userRepo->find($id);

        if (!$user) {
            return $this->api->notFound('Utilisateur introuvable');
        }

        $data = json_decode($request->getContent(), true);

        // Si pas de mot de passe fourni on en génère un
        $nouveauMdp = $data['motDePasse'] ?? $this->generatePassword();

        $user->setPassword(
            $this->hasher->hashPassword($user, $nouveauMdp)
        );

        $this->em->flush();

        return $this->api->success(
            ['motDePasse' => $nouveauMdp],
            'Mot de passe réinitialisé'
        );
    }

    // ── PATCH /api/admin/users/{id}/statut ────────────────────
    // Activer ou désactiver un utilisateur
    #[Route('/{id}/statut', name: 'admin_users_statut', methods: ['PATCH'])]
    public function toggleStatut(int $id): JsonResponse
    {
        $user = $this->userRepo->find($id);

        if (!$user) {
            return $this->api->notFound('Utilisateur introuvable');
        }

        // Empêcher de désactiver son propre compte
        /** @var \App\Entity\User $currentUser */
        $currentUser = $this->getUser();
        if ($currentUser->getId() === $user->getId()) {
            return $this->api->error('Vous ne pouvez pas désactiver votre propre compte');
        }

        $nouveauStatut = $user->getStatut() === 'actif' ? 'inactif' : 'actif';
        $user->setStatut($nouveauStatut);
        $this->em->flush();

        return $this->api->success(
            ['statut' => $nouveauStatut],
            'Statut mis à jour : ' . $nouveauStatut
        );
    }

    // ── DELETE /api/admin/users/{id} ──────────────────────────
    #[Route('/{id}', name: 'admin_users_delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $user = $this->userRepo->find($id);

        if (!$user) {
            return $this->api->notFound('Utilisateur introuvable');
        }

        // Empêcher de supprimer son propre compte
        /** @var \App\Entity\User $currentUser */
        $currentUser = $this->getUser();
        if ($currentUser->getId() === $user->getId()) {
            return $this->api->error('Vous ne pouvez pas supprimer votre propre compte');
        }

        $this->em->remove($user);
        $this->em->flush();

        return $this->api->success(null, 'Utilisateur supprimé');
    }

    // ── Helpers ───────────────────────────────────────────────

    private function formatUser(User $user): array
    {
        return [
            'id'          => $user->getId(),
            'email'       => $user->getEmail(),
            'nom'         => $user->getNom(),
            'prenom'      => $user->getPrenom(),
            'role'        => $user->getRole(),
            'estVerifie'  => $user->isEstVerifie(),
            'statut'      => $user->getStatut(),
            'derniereCnx' => $user->getDerniereCnx()?->format('Y-m-d H:i:s'),
            'createdAt'   => $user->getCreatedAt()->format('Y-m-d H:i:s'),
            'centre'      => $user->getCentre() ? [
                'id'     => $user->getCentre()->getId(),
                'nom'    => $user->getCentre()->getNom(),
                'ville'  => $user->getCentre()->getVille(),
                'statut' => $user->getCentre()->getStatut(),
            ] : null,
        ];
    }

    private function generatePassword(): string
    {
        return 'Mers@' . strtoupper(substr(uniqid(), -6));
    }
}