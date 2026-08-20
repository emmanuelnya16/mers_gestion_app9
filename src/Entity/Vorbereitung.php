<?php

namespace App\Entity;

use App\Repository\VorbereitungRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: VorbereitungRepository::class)]
#[ORM\Table(name: 'vorbereitung')]
#[ORM\HasLifecycleCallbacks]
class Vorbereitung
{
    // Types d'examens
    const EXAMEN_GOETHE = 'goethe';
    const EXAMEN_ECL    = 'ecl';
    const EXAMEN_TELC   = 'telc';
    const EXAMEN_OSD    = 'osd';

    // Niveaux éligibles
    const NIVEAUX_ELIGIBLES = ['B1', 'B2', 'C1'];

    // Type de participant
    const TYPE_INTERNE = 'interne'; // étudiant inscrit dans le centre
    const TYPE_EXTERNE = 'externe'; // vient juste pour l'examen

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Centre::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Centre $centre;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $enregistrePar;

    // Type : interne ou externe
    #[ORM\Column(type: 'string', length: 20)]
    private string $typeParticipant;

    // ── Si interne : lié à un étudiant existant ───────────────
    #[ORM\ManyToOne(targetEntity: Etudiant::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Etudiant $etudiant = null;

    // ── Si externe : infos saisies manuellement ───────────────
    #[ORM\Column(type: 'string', length: 150, nullable: true)]
    private ?string $nomExterne = null;

    #[ORM\Column(type: 'string', length: 150, nullable: true)]
    private ?string $centreProvenance = null; // Centre d'où vient l'externe

    // ── Informations communes ─────────────────────────────────
    // goethe | ecl | telc | osd
    #[ORM\Column(type: 'string', length: 20)]
    private string $examen;

    // Niveau de l'examen : B1, B2 ou C1
    #[ORM\Column(type: 'string', length: 5)]
    private string $niveauExamen;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $prix;

    #[ORM\Column(type: 'date', nullable: true)]
    private ?\DateTimeInterface $dateExamen = null;

    // en_preparation | passe | reussi | echoue
    #[ORM\Column(type: 'string', length: 20)]
    private string $statut = 'en_preparation';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->statut    = 'en_preparation';
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    // ── Méthodes métier ───────────────────────────────────────

    public function getNomParticipant(): string
    {
        if ($this->typeParticipant === self::TYPE_INTERNE && $this->etudiant) {
            return $this->etudiant->getNom();
        }
        return $this->nomExterne ?? 'Inconnu';
    }

    public function isInterne(): bool
    {
        return $this->typeParticipant === self::TYPE_INTERNE;
    }

    public function isExterne(): bool
    {
        return $this->typeParticipant === self::TYPE_EXTERNE;
    }

    public static function examensValides(): array
    {
        return [
            self::EXAMEN_GOETHE,
            self::EXAMEN_ECL,
            self::EXAMEN_TELC,
            self::EXAMEN_OSD,
        ];
    }

    public static function niveauxEligibles(): array
    {
        return self::NIVEAUX_ELIGIBLES;
    }

    // ── Getters / Setters ─────────────────────────────────────

    public function getId(): ?int { return $this->id; }

    public function getCentre(): Centre { return $this->centre; }
    public function setCentre(Centre $centre): static
    {
        $this->centre = $centre;
        return $this;
    }

    public function getEnregistrePar(): User { return $this->enregistrePar; }
    public function setEnregistrePar(User $enregistrePar): static
    {
        $this->enregistrePar = $enregistrePar;
        return $this;
    }

    public function getTypeParticipant(): string { return $this->typeParticipant; }
    public function setTypeParticipant(string $typeParticipant): static
    {
        if (!in_array($typeParticipant, [self::TYPE_INTERNE, self::TYPE_EXTERNE])) {
            throw new \InvalidArgumentException('Type invalide : interne ou externe');
        }
        $this->typeParticipant = $typeParticipant;
        return $this;
    }

    public function getEtudiant(): ?Etudiant { return $this->etudiant; }
    public function setEtudiant(?Etudiant $etudiant): static
    {
        $this->etudiant = $etudiant;
        return $this;
    }

    public function getNomExterne(): ?string { return $this->nomExterne; }
    public function setNomExterne(?string $nomExterne): static
    {
        $this->nomExterne = $nomExterne;
        return $this;
    }

    public function getCentreProvenance(): ?string { return $this->centreProvenance; }
    public function setCentreProvenance(?string $centreProvenance): static
    {
        $this->centreProvenance = $centreProvenance;
        return $this;
    }

    public function getExamen(): string { return $this->examen; }
    public function setExamen(string $examen): static
    {
        if (!in_array($examen, self::examensValides())) {
            throw new \InvalidArgumentException(
                'Examen invalide. Valeurs : ' . implode(', ', self::examensValides())
            );
        }
        $this->examen = $examen;
        return $this;
    }

    public function getNiveauExamen(): string { return $this->niveauExamen; }
    public function setNiveauExamen(string $niveauExamen): static
    {
        if (!in_array(strtoupper($niveauExamen), self::NIVEAUX_ELIGIBLES)) {
            throw new \InvalidArgumentException(
                'Niveau invalide. Valeurs : ' . implode(', ', self::NIVEAUX_ELIGIBLES)
            );
        }
        $this->niveauExamen = strtoupper($niveauExamen);
        return $this;
    }

    public function getPrix(): string { return $this->prix; }
    public function setPrix(string $prix): static
    {
        $this->prix = $prix;
        return $this;
    }

    public function getDateExamen(): ?\DateTimeInterface { return $this->dateExamen; }
    public function setDateExamen(?\DateTimeInterface $dateExamen): static
    {
        $this->dateExamen = $dateExamen;
        return $this;
    }

    public function getStatut(): string { return $this->statut; }
    public function setStatut(string $statut): static
    {
        $statutsValides = ['en_preparation', 'passe', 'reussi', 'echoue'];
        if (!in_array($statut, $statutsValides)) {
            throw new \InvalidArgumentException('Statut invalide');
        }
        $this->statut = $statut;
        return $this;
    }

    public function getNotes(): ?string { return $this->notes; }
    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
}