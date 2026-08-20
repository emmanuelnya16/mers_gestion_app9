<?php

namespace App\Controller;

use App\Repository\UserRepository;
use App\Service\ApiResponseService;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;

#[Route('/api/auth')]
class AuthController extends AbstractController
{
    public function __construct(
        private ApiResponseService $api,
        private UserRepository $userRepository,
        private UserPasswordHasherInterface $hasher,
        private JWTTokenManagerInterface $jwtManager,
    ) {}

    #[Route('/login', name: 'api_auth_login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!isset($data['email'], $data['password'])) {
            return $this->api->error('Email et mot de passe requis', 400);
        }

        $user = $this->userRepository->findByEmail($data['email']);

        if (!$user) {
            return $this->api->error('Identifiants incorrects', 401);
        }

        if (!$this->hasher->isPasswordValid($user, $data['password'])) {
            return $this->api->error('Identifiants incorrects', 401);
        }

        if (!$user->isActif()) {
            return $this->api->error('Votre compte est désactivé', 403);
        }

        // Mise à jour de la dernière connexion
        $user->setDerniereCnx(new \DateTime());
        $this->userRepository->getEntityManager()->flush();

        $token = $this->jwtManager->create($user);

        return $this->api->success([
            'token' => $token,
            'user'  => $this->formatUser($user),
        ], 'Connexion réussie');
    }

    #[Route('/me', name: 'api_auth_me', methods: ['GET'])]
    public function me(): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user = $this->getUser();

        if (!$user) {
            return $this->api->unauthorized();
        }

        return $this->api->success([
            'user' => $this->formatUser($user),
        ]);
    }

    private function formatUser(\App\Entity\User $user): array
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
            'centre'      => $user->getCentre() ? [
                'id'    => $user->getCentre()->getId(),
                'nom'   => $user->getCentre()->getNom(),
                'ville' => $user->getCentre()->getVille(),
            ] : null,
        ];
    }
}