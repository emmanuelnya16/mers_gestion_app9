<?php

namespace App\Entity;

use App\Repository\PresenceRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PresenceRepository::class)]
#[ORM\Table(
    name: 'presences',
    uniqueConstraints: [
        new ORM\UniqueConstraint(
            name: 'uq_presence_etudiant_salle_date',
            columns: ['etudiant_id', 'salle_id', 'date_seance']
        )
    ]
)]
class Presence
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Etudiant::class, inversedBy: 'presences')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Etudiant $etudiant;

    #[ORM\ManyToOne(targetEntity: Salle::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Salle $salle;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $enregistrePar;

    #[ORM\Column(type: 'date')]
    private \DateTimeInterface $dateSeance;

    // present | absent | retard | non_renseigne
    #[ORM\Column(type: 'string', length: 20)]
    private string $statut = 'non_renseigne';

    #[ORM\Column(type: 'time', nullable: true)]
    private ?\DateTimeInterface $heureArrivee = null;

    #[ORM\Column(type: 'string', length: 150, nullable: true)]
    private ?string $motifAbsence = null;

    #[ORM\Column(type: 'boolean')]
    private bool $justifie = false;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->statut    = 'non_renseigne';
        $this->justifie  = false;
        $this->createdAt = new \DateTimeImmutable();
    }

    // ── Méthodes métier ───────────────────────────────────────

    public function isPresent(): bool
    {
        return $this->statut === 'present';
    }

    public function isAbsent(): bool
    {
        return $this->statut === 'absent';
    }

    public function isRetard(): bool
    {
        return $this->statut === 'retard';
    }

    public function isNonRenseigne(): bool
    {
        return $this->statut === 'non_renseigne';
    }

    // ── Getters / Setters ─────────────────────────────────────

    public function getId(): ?int { return $this->id; }

    public function getEtudiant(): Etudiant { return $this->etudiant; }
    public function setEtudiant(Etudiant $etudiant): static
    {
        $this->etudiant = $etudiant;
        return $this;
    }

    public function getSalle(): Salle { return $this->salle; }
    public function setSalle(Salle $salle): static
    {
        $this->salle = $salle;
        return $this;
    }

    public function getEnregistrePar(): User { return $this->enregistrePar; }
    public function setEnregistrePar(User $enregistrePar): static
    {
        $this->enregistrePar = $enregistrePar;
        return $this;
    }

    public function getDateSeance(): \DateTimeInterface { return $this->dateSeance; }
    public function setDateSeance(\DateTimeInterface $dateSeance): static
    {
        $this->dateSeance = $dateSeance;
        return $this;
    }

    public function getStatut(): string { return $this->statut; }
    public function setStatut(string $statut): static
    {
        $statutsValides = ['present', 'absent', 'retard', 'non_renseigne'];
        if (!in_array($statut, $statutsValides)) {
            throw new \InvalidArgumentException(
                'Statut invalide. Valeurs acceptées : ' . implode(', ', $statutsValides)
            );
        }
        $this->statut = $statut;
        return $this;
    }

    public function getHeureArrivee(): ?\DateTimeInterface { return $this->heureArrivee; }
    public function setHeureArrivee(?\DateTimeInterface $heureArrivee): static
    {
        $this->heureArrivee = $heureArrivee;
        return $this;
    }

    public function getMotifAbsence(): ?string { return $this->motifAbsence; }
    public function setMotifAbsence(?string $motifAbsence): static
    {
        $this->motifAbsence = $motifAbsence;
        return $this;
    }

    public function isJustifie(): bool { return $this->justifie; }
    public function setJustifie(bool $justifie): static
    {
        $this->justifie = $justifie;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}