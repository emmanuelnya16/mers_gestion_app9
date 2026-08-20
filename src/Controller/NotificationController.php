<?php

namespace App\Controller;

use App\Repository\NotificationRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/notifications')]
class NotificationController extends AbstractController
{
    public function __construct(
        private ApiResponseService     $api,
        private NotificationRepository $notifRepo,
        private EntityManagerInterface $em,
    ) {}

    // ── GET /api/notifications ────────────────────────────────
    // Liste des notifications de l'utilisateur connecté
    #[Route('', name: 'notifications_list', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user = $this->getUser();

        $filtres = [];

        if ($type = $request->query->get('type')) {
            $filtres['type'] = $type;
        }

        if ($request->query->has('estLue')) {
            $filtres['estLue'] = filter_var(
                $request->query->get('estLue'),
                FILTER_VALIDATE_BOOLEAN
            );
        }

        if ($request->query->has('estTraitee')) {
            $filtres['estTraitee'] = filter_var(
                $request->query->get('estTraitee'),
                FILTER_VALIDATE_BOOLEAN
            );
        }

        if ($limit = $request->query->get('limit')) {
            $filtres['limit'] = (int)$limit;
        }

        $notifications = $this->notifRepo->findByDestinataire($user, $filtres);
        $nbNonLues     = $this->notifRepo->countNonLues($user);

        $data = array_map(fn($n) => $this->formatNotification($n), $notifications);

        return $this->api->success([
            'notifications' => $data,
            'nbNonLues'     => $nbNonLues,
            'total'         => count($data),
        ]);
    }

    // ── GET /api/notifications/badge ──────────────────────────
    // Juste le compteur pour le badge dans la sidebar
    #[Route('/badge', name: 'notifications_badge', methods: ['GET'])]
    public function badge(): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user      = $this->getUser();
        $nbNonLues = $this->notifRepo->countNonLues($user);

        return $this->api->success(['nbNonLues' => $nbNonLues]);
    }

    // ── PATCH /api/notifications/{id}/lue ─────────────────────
    // Marquer une notification comme lue
    #[Route('/{id}/lue', name: 'notifications_marquer_lue', methods: ['PATCH'])]
    public function marquerLue(int $id): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user  = $this->getUser();
        $notif = $this->notifRepo->find($id);

        if (!$notif) {
            return $this->api->notFound('Notification introuvable');
        }

        if ($notif->getDestinataire()->getId() !== $user->getId()) {
            return $this->api->forbidden('Accès non autorisé');
        }

        $notif->marquerLue();
        $this->em->flush();

        return $this->api->success(null, 'Notification marquée comme lue');
    }

    // ── PATCH /api/notifications/{id}/traitee ─────────────────
    // Marquer une notification comme traitée
    #[Route('/{id}/traitee', name: 'notifications_marquer_traitee', methods: ['PATCH'])]
    public function marquerTraitee(int $id): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user  = $this->getUser();
        $notif = $this->notifRepo->find($id);

        if (!$notif) {
            return $this->api->notFound('Notification introuvable');
        }

        if ($notif->getDestinataire()->getId() !== $user->getId()) {
            return $this->api->forbidden('Accès non autorisé');
        }

        $notif->marquerTraitee();
        $this->em->flush();

        return $this->api->success(null, 'Notification marquée comme traitée');
    }

    // ── PATCH /api/notifications/tout-lire ────────────────────
    // Marquer toutes les notifications comme lues
    #[Route('/tout-lire', name: 'notifications_tout_lire', methods: ['PATCH'])]
    public function toutMarquerLu(): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user = $this->getUser();

        $this->notifRepo->marquerToutesLues($user);

        return $this->api->success(null, 'Toutes les notifications ont été marquées comme lues');
    }

    // ── DELETE /api/notifications/{id} ────────────────────────
    #[Route('/{id}', name: 'notifications_delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user  = $this->getUser();
        $notif = $this->notifRepo->find($id);

        if (!$notif) {
            return $this->api->notFound('Notification introuvable');
        }

        if ($notif->getDestinataire()->getId() !== $user->getId()) {
            return $this->api->forbidden('Accès non autorisé');
        }

        $this->em->remove($notif);
        $this->em->flush();

        return $this->api->success(null, 'Notification supprimée');
    }

    // ── Helpers ───────────────────────────────────────────────

    private function formatNotification($n): array
    {
        return [
            'id'         => $n->getId(),
            'type'       => $n->getType(),
            'titre'      => $n->getTitre(),
            'message'    => $n->getMessage(),
            'estLue'     => $n->isEstLue(),
            'estTraitee' => $n->isEstTraitee(),
            'etudiant'   => $n->getEtudiant() ? [
                'id'  => $n->getEtudiant()->getId(),
                'nom' => $n->getEtudiant()->getNom(),
            ] : null,
            'salle'      => $n->getSalle() ? [
                'id'  => $n->getSalle()->getId(),
                'nom' => $n->getSalle()->getNom(),
            ] : null,
            'centre'     => $n->getCentre() ? [
                'id'  => $n->getCentre()->getId(),
                'nom' => $n->getCentre()->getNom(),
            ] : null,
            'createdAt'  => $n->getCreatedAt()->format('Y-m-d H:i:s'),
            'tempsEcoule' => $this->tempsEcoule($n->getCreatedAt()),
        ];
    }

    private function tempsEcoule(\DateTimeImmutable $date): string
    {
        $now  = new \DateTimeImmutable();
        $diff = $now->getTimestamp() - $date->getTimestamp();

        if ($diff < 60)     return 'À l\'instant';
        if ($diff < 3600)   return 'il y a ' . floor($diff / 60) . ' min';
        if ($diff < 86400)  return 'il y a ' . floor($diff / 3600) . 'h';
        if ($diff < 604800) return 'il y a ' . floor($diff / 86400) . ' jours';

        return $date->format('d/m/Y');
    }
}