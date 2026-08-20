<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['email'], message: 'Cet email est déjà utilisé.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Centre::class, inversedBy: 'users')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Centre $centre = null;

    #[ORM\Column(type: 'string', length: 150, unique: true)]
    private string $email;

    #[ORM\Column(type: 'string')]
    private string $password;

    #[ORM\Column(type: 'json')]
    private array $roles = [];

    #[ORM\Column(type: 'string', length: 100)]
    private string $nom;

    #[ORM\Column(type: 'string', length: 100)]
    private string $prenom;

    // 'admin' ou 'centre' — détermine les droits métier
    #[ORM\Column(type: 'string', length: 20)]
    private string $role;

    #[ORM\Column(type: 'boolean')]
    private bool $estVerifie = false;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $tokenReset = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTime $tokenResetExp = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTime $derniereCnx = null;

    #[ORM\Column(type: 'string', length: 20)]
    private string $statut = 'actif';

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->roles     = [];
        $this->estVerifie = false;
        $this->statut    = 'actif';
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    // ── Interface UserInterface ───────────────────────────────

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        $roles = $this->roles;

        if ($this->role === 'admin') {
            $roles[] = 'ROLE_ADMIN';
        } elseif ($this->role === 'centre') {
            $roles[] = 'ROLE_CENTRE';
        }

        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    public function eraseCredentials(): void
    {
        // Rien à effacer ici
    }

    // ── Interface PasswordAuthenticatedUserInterface ──────────

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;
        return $this;
    }

    // ── Getters / Setters ─────────────────────────────────────

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCentre(): ?Centre
    {
        return $this->centre;
    }

    public function setCentre(?Centre $centre): static
    {
        $this->centre = $centre;
        return $this;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;
        return $this;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;
        return $this;
    }

    public function getPrenom(): string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): static
    {
        $this->prenom = $prenom;
        return $this;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function setRole(string $role): static
    {
        $this->role = $role;
        return $this;
    }

    public function isEstVerifie(): bool
    {
        return $this->estVerifie;
    }

    public function setEstVerifie(bool $estVerifie): static
    {
        $this->estVerifie = $estVerifie;
        return $this;
    }

    public function getTokenReset(): ?string
    {
        return $this->tokenReset;
    }

    public function setTokenReset(?string $tokenReset): static
    {
        $this->tokenReset = $tokenReset;
        return $this;
    }

    public function getTokenResetExp(): ?\DateTime
    {
        return $this->tokenResetExp;
    }

    public function setTokenResetExp(?\DateTime $tokenResetExp): static
    {
        $this->tokenResetExp = $tokenResetExp;
        return $this;
    }

    public function getDerniereCnx(): ?\DateTime
    {
        return $this->derniereCnx;
    }

    public function setDerniereCnx(?\DateTime $derniereCnx): static
    {
        $this->derniereCnx = $derniereCnx;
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

    public function isActif(): bool
    {
        return $this->statut === 'actif';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isCentre(): bool
    {
        return $this->role === 'centre';
    }
}