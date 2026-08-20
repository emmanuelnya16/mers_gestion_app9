<?php

namespace App\Entity;

use App\Repository\SalleRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SalleRepository::class)]
#[ORM\Table(name: 'salles')]
#[ORM\HasLifecycleCallbacks]
class Salle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Centre::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Centre $centre;

    #[ORM\Column(type: 'string', length: 100)]
    private string $nom;

    #[ORM\Column(type: 'smallint')]
    private int $capaciteMax;

    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    private ?string $joursCours = null; // ex : Lun,Mer,Ven

    #[ORM\Column(type: 'time', nullable: true)]
    private ?\DateTimeInterface $heureDebut = null;

    #[ORM\Column(type: 'time', nullable: true)]
    private ?\DateTimeInterface $heureFin = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: 'string', length: 20)]
    private string $statut = 'active';

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    #[ORM\OneToMany(mappedBy: 'salle', targetEntity: Etudiant::class)]
    private Collection $etudiants;

    public function __construct()
    {
        $this->statut    = 'active';
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
        $this->etudiants = new ArrayCollection();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getTauxOccupation(): float
    {
        if ($this->capaciteMax <= 0) return 0;
        $nbActifs = $this->etudiants->filter(
            fn(Etudiant $e) => $e->isActif()
        )->count();
        return round(($nbActifs / $this->capaciteMax) * 100, 1);
    }

    public function getNbEtudiantsActifs(): int
    {
        return $this->etudiants->filter(
            fn(Etudiant $e) => $e->isActif()
        )->count();
    }

    public function isEnSurcharge(): bool
    {
        return $this->getTauxOccupation() > 85;
    }

    public function isActif(): bool
    {
        return $this->statut === 'active';
    }

    // ── Getters / Setters ─────────────────────────────────────

    public function getId(): ?int { return $this->id; }

    public function getCentre(): Centre { return $this->centre; }
    public function setCentre(Centre $centre): static
    {
        $this->centre = $centre;
        return $this;
    }

    public function getNom(): string { return $this->nom; }
    public function setNom(string $nom): static
    {
        $this->nom = $nom;
        return $this;
    }

    public function getCapaciteMax(): int { return $this->capaciteMax; }
    public function setCapaciteMax(int $capaciteMax): static
    {
        $this->capaciteMax = $capaciteMax;
        return $this;
    }

    public function getJoursCours(): ?string { return $this->joursCours; }
    public function setJoursCours(?string $joursCours): static
    {
        $this->joursCours = $joursCours;
        return $this;
    }

    public function getHeureDebut(): ?\DateTimeInterface { return $this->heureDebut; }
    public function setHeureDebut(?\DateTimeInterface $heureDebut): static
    {
        $this->heureDebut = $heureDebut;
        return $this;
    }

    public function getHeureFin(): ?\DateTimeInterface { return $this->heureFin; }
    public function setHeureFin(?\DateTimeInterface $heureFin): static
    {
        $this->heureFin = $heureFin;
        return $this;
    }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): static
    {
        $this->description = $description;
        return $this;
    }

    public function getStatut(): string { return $this->statut; }
    public function setStatut(string $statut): static
    {
        $this->statut = $statut;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
    public function getEtudiants(): Collection { return $this->etudiants; }
}