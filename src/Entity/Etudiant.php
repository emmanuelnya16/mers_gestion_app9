<?php

namespace App\Entity;

use App\Repository\EtudiantRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: EtudiantRepository::class)]
#[ORM\Table(name: 'etudiants')]
#[ORM\HasLifecycleCallbacks]
class Etudiant
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    // ── Relations ─────────────────────────────────────────────

    #[ORM\ManyToOne(targetEntity: Centre::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Centre $centre;

    #[ORM\ManyToOne(targetEntity: Niveau::class, inversedBy: 'etudiants')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Niveau $niveau;

    #[ORM\ManyToOne(targetEntity: Salle::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Salle $salle = null;

    // ── Informations personnelles ─────────────────────────────

    #[ORM\Column(type: 'string', length: 150)]
    private string $nom; // Nom complet

    #[ORM\Column(type: 'date')]
    private \DateTimeInterface $dateNaissance;

    #[ORM\Column(type: 'string', length: 20)]
    private string $telephone;

    #[ORM\Column(type: 'string', length: 150, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(type: 'string', length: 150, nullable: true)]
    private ?string $nomRepresentant = null;

    #[ORM\Column(type: 'string', length: 20)]
    private string $telephoneRepresentant;

    // ── Informations financières ──────────────────────────────

    // Montant du niveau au moment de l'inscription (snapshot immuable)
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $montantNiveau;

    // Réduction accordée
    #[ORM\Column(type: 'boolean')]
    private bool $hasReduction = false;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $montantReduction = '0.00';

    // Montant net = montantNiveau - montantReduction
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $montantNet;

    // Avance versée à l'inscription
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $montantAvance;

    // Reste à payer = montantNet - montantAvance
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $montantRestant;

    // Mode de paiement de l'avance
    #[ORM\Column(type: 'string', length: 30)]
    private string $methodePaiement; // especes | mobile_money

    // Nombre de tranches supplémentaires (0, 1, 2 ou 3)
    #[ORM\Column(type: 'smallint')]
    private int $nombreTranches = 0;

    // Statut financier
    #[ORM\Column(type: 'string', length: 20)]
    private string $statutPaiement = 'en_cours'; // solde | en_cours | en_retard

    // ── Vorbereitung ──────────────────────────────────────────

    #[ORM\Column(type: 'boolean')]
    private bool $estVorbereitung = false;

    // ── Statut général ────────────────────────────────────────

    #[ORM\Column(type: 'string', length: 20)]
    private string $statut = 'actif'; // actif | archive

    #[ORM\Column(type: 'date')]
    private \DateTimeInterface $dateInscription;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    // ── Relations enfants ─────────────────────────────────────

    #[ORM\OneToMany(mappedBy: 'etudiant', targetEntity: Paiement::class)]
    private Collection $paiements;

    #[ORM\OneToMany(mappedBy: 'etudiant', targetEntity: HistoriqueNiveau::class)]
    private Collection $historiqueNiveaux;

    #[ORM\OneToMany(mappedBy: 'etudiant', targetEntity: Presence::class)]
    private Collection $presences;

    public function __construct()
    {
        $this->statut          = 'actif';
        $this->statutPaiement  = 'en_cours';
        $this->hasReduction    = false;
        $this->montantReduction = '0.00';
        $this->estVorbereitung  = false;
        $this->nombreTranches   = 0;
        $this->dateInscription  = new \DateTime();
        $this->createdAt        = new \DateTimeImmutable();
        $this->updatedAt        = new \DateTimeImmutable();
        $this->paiements        = new ArrayCollection();
        $this->historiqueNiveaux = new ArrayCollection();
        $this->presences        = new ArrayCollection();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    // ── Méthodes métier ───────────────────────────────────────

    /**
     * Calcule et met à jour montantNet et montantRestant
     * À appeler après chaque modification de montantReduction ou montantAvance
     */
    public function recalculerMontants(): void
    {
        $net = (float)$this->montantNiveau - (float)$this->montantReduction;
        $this->montantNet      = (string)max(0, $net);
        $this->montantRestant  = (string)max(0, $net - (float)$this->montantAvance);

        // Mettre à jour le statut paiement
        if ((float)$this->montantRestant <= 0) {
            $this->statutPaiement = 'solde';
        } else {
            if ($this->statutPaiement === 'solde') {
                $this->statutPaiement = 'en_cours';
            }
        }
    }

    /**
     * Calcule le montant par tranche
     */
    public function getMontantParTranche(): float
    {
        if ($this->nombreTranches <= 0) {
            return 0;
        }
        return round((float)$this->montantRestant / $this->nombreTranches, 2);
    }

    public function isActif(): bool
    {
        return $this->statut === 'actif';
    }

    public function isSolde(): bool
    {
        return $this->statutPaiement === 'solde';
    }

    public function isEnRetard(): bool
    {
        return $this->statutPaiement === 'en_retard';
    }

    // ── Getters / Setters ─────────────────────────────────────

    public function getId(): ?int { return $this->id; }

    public function getCentre(): Centre { return $this->centre; }
    public function setCentre(Centre $centre): static
    {
        $this->centre = $centre;
        return $this;
    }

    public function getNiveau(): Niveau { return $this->niveau; }
    public function setNiveau(Niveau $niveau): static
    {
        $this->niveau = $niveau;
        return $this;
    }

    public function getSalle(): ?Salle { return $this->salle; }
    public function setSalle(?Salle $salle): static
    {
        $this->salle = $salle;
        return $this;
    }

    public function getNom(): string { return $this->nom; }
    public function setNom(string $nom): static
    {
        $this->nom = $nom;
        return $this;
    }

    public function getDateNaissance(): \DateTimeInterface { return $this->dateNaissance; }
    public function setDateNaissance(\DateTimeInterface $dateNaissance): static
    {
        $this->dateNaissance = $dateNaissance;
        return $this;
    }

    public function getTelephone(): string { return $this->telephone; }
    public function setTelephone(string $telephone): static
    {
        $this->telephone = $telephone;
        return $this;
    }

    public function getEmail(): ?string { return $this->email; }
    public function setEmail(?string $email): static
    {
        $this->email = $email;
        return $this;
    }

    public function getNomRepresentant(): ?string { return $this->nomRepresentant; }
    public function setNomRepresentant(?string $nomRepresentant): static
    {
        $this->nomRepresentant = $nomRepresentant;
        return $this;
    }

    public function getTelephoneRepresentant(): string { return $this->telephoneRepresentant; }
    public function setTelephoneRepresentant(string $telephoneRepresentant): static
    {
        $this->telephoneRepresentant = $telephoneRepresentant;
        return $this;
    }

    public function getMontantNiveau(): string { return $this->montantNiveau; }
    public function setMontantNiveau(string $montantNiveau): static
    {
        $this->montantNiveau = $montantNiveau;
        return $this;
    }

    public function isHasReduction(): bool { return $this->hasReduction; }
    public function setHasReduction(bool $hasReduction): static
    {
        $this->hasReduction = $hasReduction;
        return $this;
    }

    public function getMontantReduction(): string { return $this->montantReduction; }
    public function setMontantReduction(string $montantReduction): static
    {
        $this->montantReduction = $montantReduction;
        return $this;
    }

    public function getMontantNet(): string { return $this->montantNet; }
    public function setMontantNet(string $montantNet): static
    {
        $this->montantNet = $montantNet;
        return $this;
    }

    public function getMontantAvance(): string { return $this->montantAvance; }
    public function setMontantAvance(string $montantAvance): static
    {
        $this->montantAvance = $montantAvance;
        return $this;
    }

    public function getMontantRestant(): string { return $this->montantRestant; }
    public function setMontantRestant(string $montantRestant): static
    {
        $this->montantRestant = $montantRestant;
        return $this;
    }

    public function getMethodePaiement(): string { return $this->methodePaiement; }
    public function setMethodePaiement(string $methodePaiement): static
    {
        $this->methodePaiement = $methodePaiement;
        return $this;
    }

    public function getNombreTranches(): int { return $this->nombreTranches; }
    public function setNombreTranches(int $nombreTranches): static
    {
        $this->nombreTranches = $nombreTranches;
        return $this;
    }

    public function getStatutPaiement(): string { return $this->statutPaiement; }
    public function setStatutPaiement(string $statutPaiement): static
    {
        $this->statutPaiement = $statutPaiement;
        return $this;
    }

    public function isEstVorbereitung(): bool { return $this->estVorbereitung; }
    public function setEstVorbereitung(bool $estVorbereitung): static
    {
        $this->estVorbereitung = $estVorbereitung;
        return $this;
    }

    public function getStatut(): string { return $this->statut; }
    public function setStatut(string $statut): static
    {
        $this->statut = $statut;
        return $this;
    }

    public function getDateInscription(): \DateTimeInterface { return $this->dateInscription; }
    public function setDateInscription(\DateTimeInterface $dateInscription): static
    {
        $this->dateInscription = $dateInscription;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    public function getPaiements(): Collection { return $this->paiements; }
    public function getHistoriqueNiveaux(): Collection { return $this->historiqueNiveaux; }
    public function getPresences(): Collection { return $this->presences; }
}