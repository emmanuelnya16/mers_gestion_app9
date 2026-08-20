<?php

namespace App\Entity;

use App\Repository\NiveauRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: NiveauRepository::class)]
#[ORM\Table(name: 'niveaux')]
#[ORM\HasLifecycleCallbacks]
class Niveau
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 5, unique: true)]
    private string $code; // A1, A2, B1, B2, C1

    #[ORM\Column(type: 'string', length: 100)]
    private string $libelle; // ex : Niveau A1 — Débutant

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $montant; // Prix en FCFA

    #[ORM\Column(type: 'string', length: 50)]
    private string $duree; // ex : 3 mois, 6 mois

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: 'string', length: 20)]
    private string $statut = 'actif';

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    // Relations
    #[ORM\OneToMany(mappedBy: 'niveau', targetEntity: Etudiant::class)]
    private Collection $etudiants;

    public function __construct()
    {
        $this->statut    = 'actif';
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
        $this->etudiants = new ArrayCollection();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    // ── Getters / Setters ─────────────────────────────────────

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $codesValides = ['A1', 'A2', 'B1', 'B2', 'C1'];
        if (!in_array(strtoupper($code), $codesValides)) {
            throw new \InvalidArgumentException(
                'Code invalide. Valeurs acceptées : ' . implode(', ', $codesValides)
            );
        }
        $this->code = strtoupper($code);
        return $this;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = $libelle;
        return $this;
    }

    public function getMontant(): string
    {
        return $this->montant;
    }

    public function setMontant(string|float $montant): static
    {
        if ((float)$montant <= 0) {
            throw new \InvalidArgumentException('Le montant doit être supérieur à 0');
        }
        $this->montant = (string)$montant;
        return $this;
    }

    public function getDuree(): string
    {
        return $this->duree;
    }

    public function setDuree(string $duree): static
    {
        $this->duree = $duree;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;
        return $this;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function setStatut(string $statut): static
    {
        $this->statut = $statut;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getEtudiants(): Collection
    {
        return $this->etudiants;
    }

    public function isActif(): bool
    {
        return $this->statut === 'actif';
    }

    public function getMontantFormate(): string
    {
        return number_format((float)$this->montant, 0, ',', ' ') . ' FCFA';
    }
}