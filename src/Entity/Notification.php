<?php

namespace App\Entity;

use App\Repository\NotificationRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Table(name: 'notifications')]
#[ORM\Index(columns: ['destinataire_id', 'est_lue'], name: 'idx_notif_destinataire_lu')]
#[ORM\Index(columns: ['created_at'], name: 'idx_notif_created_at')]
class Notification
{
    // Types de notifications
    const TYPE_RETARD_PAIEMENT  = 'retard_paiement';
    const TYPE_PAIEMENT_RECU    = 'paiement_recu';
    const TYPE_SURCHARGE_SALLE  = 'surcharge_salle';
    const TYPE_RAPPEL_EXAMEN    = 'rappel_examen';
    const TYPE_NOUVEAU_CENTRE   = 'nouveau_centre';
    const TYPE_SYSTEME          = 'systeme';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $destinataire;

    #[ORM\Column(type: 'string', length: 30)]
    private string $type;

    #[ORM\Column(type: 'string', length: 150)]
    private string $titre;

    #[ORM\Column(type: 'text')]
    private string $message;

    // Contexte optionnel selon le type
    #[ORM\ManyToOne(targetEntity: Etudiant::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Etudiant $etudiant = null;

    #[ORM\ManyToOne(targetEntity: Salle::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Salle $salle = null;

    #[ORM\ManyToOne(targetEntity: Centre::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Centre $centre = null;

    #[ORM\Column(type: 'boolean')]
    private bool $estLue = false;

    #[ORM\Column(type: 'boolean')]
    private bool $estTraitee = false;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->estLue     = false;
        $this->estTraitee = false;
        $this->createdAt  = new \DateTimeImmutable();
    }

    // ── Méthodes métier ───────────────────────────────────────

    public function marquerLue(): void
    {
        $this->estLue = true;
    }

    public function marquerTraitee(): void
    {
        $this->estLue     = true;
        $this->estTraitee = true;
    }

    public static function typesValides(): array
    {
        return [
            self::TYPE_RETARD_PAIEMENT,
            self::TYPE_PAIEMENT_RECU,
            self::TYPE_SURCHARGE_SALLE,
            self::TYPE_RAPPEL_EXAMEN,
            self::TYPE_NOUVEAU_CENTRE,
            self::TYPE_SYSTEME,
        ];
    }

    // ── Getters / Setters ─────────────────────────────────────

    public function getId(): ?int { return $this->id; }

    public function getDestinataire(): User { return $this->destinataire; }
    public function setDestinataire(User $destinataire): static
    {
        $this->destinataire = $destinataire;
        return $this;
    }

    public function getType(): string { return $this->type; }
    public function setType(string $type): static
    {
        $this->type = $type;
        return $this;
    }

    public function getTitre(): string { return $this->titre; }
    public function setTitre(string $titre): static
    {
        $this->titre = $titre;
        return $this;
    }

    public function getMessage(): string { return $this->message; }
    public function setMessage(string $message): static
    {
        $this->message = $message;
        return $this;
    }

    public function getEtudiant(): ?Etudiant { return $this->etudiant; }
    public function setEtudiant(?Etudiant $etudiant): static
    {
        $this->etudiant = $etudiant;
        return $this;
    }

    public function getSalle(): ?Salle { return $this->salle; }
    public function setSalle(?Salle $salle): static
    {
        $this->salle = $salle;
        return $this;
    }

    public function getCentre(): ?Centre { return $this->centre; }
    public function setCentre(?Centre $centre): static
    {
        $this->centre = $centre;
        return $this;
    }

    public function isEstLue(): bool { return $this->estLue; }
    public function setEstLue(bool $estLue): static
    {
        $this->estLue = $estLue;
        return $this;
    }

    public function isEstTraitee(): bool { return $this->estTraitee; }
    public function setEstTraitee(bool $estTraitee): static
    {
        $this->estTraitee = $estTraitee;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}