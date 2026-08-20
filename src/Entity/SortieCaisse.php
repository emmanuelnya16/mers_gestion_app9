<?php

namespace App\Entity;

use App\Repository\SortieCaisseRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SortieCaisseRepository::class)]
#[ORM\Table(name: 'sorties_caisse')]
#[ORM\HasLifecycleCallbacks]
class SortieCaisse
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Centre::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Centre $centre;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $declarePar;

    #[ORM\Column(type: 'string', length: 255)]
    private string $motif;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $montant;

    #[ORM\Column(type: 'date')]
    private \DateTimeInterface $dateSortie;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(type: 'string', length: 255)]
    private string $personneApayer;

    public function __construct()
    {
        $this->dateSortie = new \DateTime();
        $this->createdAt  = new \DateTimeImmutable();
        $this->updatedAt  = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    // ── Getters / Setters ─────────────────────────────────────

    public function getId(): ?int { return $this->id; }

    public function getCentre(): Centre { return $this->centre; }
    public function setCentre(Centre $centre): static
    {
        $this->centre = $centre;
        return $this;
    }

    public function getDeclarePar(): User { return $this->declarePar; }
    public function setDeclarePar(User $declarePar): static
    {
        $this->declarePar = $declarePar;
        return $this;
    }

    public function getMotif(): string { return $this->motif; }
    public function setMotif(string $motif): static
    {
        $this->motif = $motif;
        return $this;
    }

    public function getMontant(): string { return $this->montant; }
    public function setMontant(string $montant): static
    {
        if ((float)$montant <= 0) {
            throw new \InvalidArgumentException('Le montant doit être supérieur à 0');
        }
        $this->montant = $montant;
        return $this;
    }

    public function getDateSortie(): \DateTimeInterface { return $this->dateSortie; }
    public function setDateSortie(\DateTimeInterface $dateSortie): static
    {
        $this->dateSortie = $dateSortie;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    public function getPersonneApayer(): string { return $this->personneApayer; }
    public function setPersonneApayer(string $personneApayer): static
    {
        $this->personneApayer = $personneApayer;
        return $this;
    }
}