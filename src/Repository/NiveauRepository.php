<?php

namespace App\Repository;

use App\Entity\Niveau;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class NiveauRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Niveau::class);
    }

    public function findAllActifs(): array
    {
        return $this->createQueryBuilder('n')
            ->where('n.statut = :statut')
            ->setParameter('statut', 'actif')
            ->orderBy('n.code', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByCode(string $code): ?Niveau
    {
        return $this->findOneBy(['code' => strtoupper($code)]);
    }

    public function codeExiste(string $code, ?int $excludeId = null): bool
    {
        $qb = $this->createQueryBuilder('n')
            ->where('n.code = :code')
            ->setParameter('code', strtoupper($code));

        if ($excludeId) {
            $qb->andWhere('n.id != :id')
               ->setParameter('id', $excludeId);
        }

        return (bool) $qb->getQuery()->getOneOrNullResult();
    }
}