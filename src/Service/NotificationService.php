<?php

namespace App\Service;

use App\Entity\Centre;
use App\Entity\Etudiant;
use App\Entity\Notification;
use App\Entity\Salle;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

class NotificationService
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserRepository         $userRepo,
    ) {}

    // ── Créer une notification pour un utilisateur ────────────
    public function creer(
        User      $destinataire,
        string    $type,
        string    $titre,
        string    $message,
        ?Etudiant $etudiant = null,
        ?Salle    $salle    = null,
        ?Centre   $centre   = null,
    ): Notification {
        $notif = new Notification();
        $notif->setDestinataire($destinataire);
        $notif->setType($type);
        $notif->setTitre($titre);
        $notif->setMessage($message);
        $notif->setEtudiant($etudiant);
        $notif->setSalle($salle);
        $notif->setCentre($centre);

        $this->em->persist($notif);

        return $notif;
    }

    // ── Notifier le centre ET tous les admins ─────────────────
    public function notifierCentreEtAdmins(
        User      $userCentre,
        string    $type,
        string    $titre,
        string    $message,
        ?Etudiant $etudiant = null,
        ?Salle    $salle    = null,
        ?Centre   $centre   = null,
    ): void {
        // Notification pour le responsable du centre
        $this->creer($userCentre, $type, $titre, $message, $etudiant, $salle, $centre);

        // Notification pour tous les admins
        $admins = $this->userRepo->createQueryBuilder('u')
            ->where('u.role = :role')
            ->andWhere('u.statut = :statut')
            ->setParameter('role', 'admin')
            ->setParameter('statut', 'actif')
            ->getQuery()
            ->getResult();

        foreach ($admins as $admin) {
            $this->creer($admin, $type, $titre, $message, $etudiant, $salle, $centre);
        }

        $this->em->flush();
    }

    // ── Cas métier : retard de paiement ───────────────────────
    public function notifierRetardPaiement(User $userCentre, Etudiant $etudiant): void
    {
        $titre   = 'Retard de paiement';
        $message = sprintf(
            '%s doit encore %s FCFA. Son dossier est en retard de paiement.',
            $etudiant->getNom(),
            number_format((float)$etudiant->getMontantRestant(), 0, ',', ' ')
        );

        $this->notifierCentreEtAdmins(
            $userCentre,
            Notification::TYPE_RETARD_PAIEMENT,
            $titre,
            $message,
            $etudiant,
            null,
            $etudiant->getCentre()
        );
    }

    // ── Cas métier : paiement reçu ────────────────────────────
    public function notifierPaiementRecu(User $userCentre, Etudiant $etudiant, float $montant): void
    {
        $titre   = 'Paiement reçu';
        $message = sprintf(
            '%s a effectué un versement de %s FCFA. Reste dû : %s FCFA.',
            $etudiant->getNom(),
            number_format($montant, 0, ',', ' '),
            number_format((float)$etudiant->getMontantRestant(), 0, ',', ' ')
        );

        $this->notifierCentreEtAdmins(
            $userCentre,
            Notification::TYPE_PAIEMENT_RECU,
            $titre,
            $message,
            $etudiant,
            null,
            $etudiant->getCentre()
        );
    }

    // ── Cas métier : surcharge salle ──────────────────────────
    public function notifierSurchargeSalle(User $userCentre, Salle $salle): void
    {
        $titre   = 'Surcharge de salle';
        $message = sprintf(
            'La salle "%s" dépasse 85%% de sa capacité (%d/%d étudiants — %s%%).',
            $salle->getNom(),
            $salle->getNbEtudiantsActifs(),
            $salle->getCapaciteMax(),
            $salle->getTauxOccupation()
        );

        $this->notifierCentreEtAdmins(
            $userCentre,
            Notification::TYPE_SURCHARGE_SALLE,
            $titre,
            $message,
            null,
            $salle,
            $salle->getCentre()
        );
    }

    // ── Cas métier : nouveau centre créé ──────────────────────
    public function notifierNouveauCentre(Centre $centre): void
    {
        $admins = $this->userRepo->createQueryBuilder('u')
            ->where('u.role = :role')
            ->andWhere('u.statut = :statut')
            ->setParameter('role', 'admin')
            ->setParameter('statut', 'actif')
            ->getQuery()
            ->getResult();

        foreach ($admins as $admin) {
            $this->creer(
                $admin,
                Notification::TYPE_NOUVEAU_CENTRE,
                'Nouveau centre créé',
                sprintf('Le centre "%s" (%s) a été créé avec succès.', $centre->getNom(), $centre->getVille()),
                null,
                null,
                $centre
            );
        }

        $this->em->flush();
    }
}