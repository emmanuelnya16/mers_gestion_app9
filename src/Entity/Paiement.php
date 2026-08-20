<?php

namespace App\Entity;

use App\Repository\PaiementRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PaiementRepository::class)]
#[ORM\Table(name: 'paiements')]
class Paiement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Etudiant::class, inversedBy: 'paiements')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Etudiant $etudiant;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $enregistrePar;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $montant;

    #[ORM\Column(type: 'string', length: 30)]
    private string $methodePaiement; // especes | mobile_money

    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    private ?string $referencePaiement = null; // N° transaction MoMo ou reçu

    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    private ?string $numeroCheque = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: 'date')]
    private \DateTimeInterface $dateVersement;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt      = new \DateTimeImmutable();
        $this->dateVersement  = new \DateTime();
    }

    // ── Getters / Setters ─────────────────────────────────────

    public function getId(): ?int { return $this->id; }

    public function getEtudiant(): Etudiant { return $this->etudiant; }
    public function setEtudiant(Etudiant $etudiant): static
    {
        $this->etudiant = $etudiant;
        return $this;
    }

    public function getEnregistrePar(): User { return $this->enregistrePar; }
    public function setEnregistrePar(User $enregistrePar): static
    {
        $this->enregistrePar = $enregistrePar;
        return $this;
    }

    public function getMontant(): string { return $this->montant; }
    public function setMontant(string $montant): static
    {
        $this->montant = $montant;
        return $this;
    }

    public function getMethodePaiement(): string { return $this->methodePaiement; }
    public function setMethodePaiement(string $methodePaiement): static
    {
        $this->methodePaiement = $methodePaiement;
        return $this;
    }

    public function getReferencePaiement(): ?string { return $this->referencePaiement; }
    public function setReferencePaiement(?string $referencePaiement): static
    {
        $this->referencePaiement = $referencePaiement;
        return $this;
    }

    public function getNumeroCheque(): ?string { return $this->numeroCheque; }
    public function setNumeroCheque(?string $numeroCheque): static
    {
        $this->numeroCheque = $numeroCheque;
        return $this;
    }

    public function getNotes(): ?string { return $this->notes; }
    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;
        return $this;
    }

    public function getDateVersement(): \DateTimeInterface { return $this->dateVersement; }
    public function setDateVersement(\DateTimeInterface $dateVersement): static
    {
        $this->dateVersement = $dateVersement;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}