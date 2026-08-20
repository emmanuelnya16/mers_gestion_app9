<?php

namespace App\Entity;

use App\Repository\HistoriqueNiveauRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: HistoriqueNiveauRepository::class)]
#[ORM\Table(name: 'historique_niveaux')]
class HistoriqueNiveau
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Etudiant::class, inversedBy: 'historiqueNiveaux')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Etudiant $etudiant;

    #[ORM\ManyToOne(targetEntity: Niveau::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Niveau $ancienNiveau;

    #[ORM\ManyToOne(targetEntity: Niveau::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Niveau $nouveauNiveau;

    // passage | redoublement | reinscription
    #[ORM\Column(type: 'string', length: 30)]
    private string $motif;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $enregistrePar;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    // ── Getters / Setters ─────────────────────────────────────

    public function getId(): ?int { return $this->id; }

    public function getEtudiant(): Etudiant { return $this->etudiant; }
    public function setEtudiant(Etudiant $etudiant): static
    {
        $this->etudiant = $etudiant;
        return $this;
    }

    public function getAncienNiveau(): Niveau { return $this->ancienNiveau; }
    public function setAncienNiveau(Niveau $ancienNiveau): static
    {
        $this->ancienNiveau = $ancienNiveau;
        return $this;
    }

    public function getNouveauNiveau(): Niveau { return $this->nouveauNiveau; }
    public function setNouveauNiveau(Niveau $nouveauNiveau): static
    {
        $this->nouveauNiveau = $nouveauNiveau;
        return $this;
    }

    public function getMotif(): string { return $this->motif; }
    public function setMotif(string $motif): static
    {
        $motifsValides = ['passage', 'redoublement', 'reinscription'];
        if (!in_array($motif, $motifsValides)) {
            throw new \InvalidArgumentException(
                'Motif invalide. Valeurs acceptées : ' . implode(', ', $motifsValides)
            );
        }
        $this->motif = $motif;
        return $this;
    }

    public function getNotes(): ?string { return $this->notes; }
    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;
        return $this;
    }

    public function getEnregistrePar(): User { return $this->enregistrePar; }
    public function setEnregistrePar(User $enregistrePar): static
    {
        $this->enregistrePar = $enregistrePar;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}