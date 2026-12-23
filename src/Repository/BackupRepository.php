<?php

namespace App\Repository;

use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Backup>
 */
class BackupRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $managerRegistry)
    {
        parent::__construct($managerRegistry, Backup::class);
    }

    /**
     * @return int Return the number of failed backups since the last successful backup
     */
    public function countFailedBackupsSinceLastSuccess(Backup $backup): int
    {
        /** @var ?Backup */
        $lastSuccessBackup = $this->createQueryBuilder('b')
            ->where("b.currentPlace = 'backuped'")
            ->andWhere('b.backupConfiguration = :backupConfiguration')
            ->setParameter('backupConfiguration', $backup->getBackupConfiguration())
            ->orderBy('b.id', SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        $qb = $this->createQueryBuilder('b');
        $qb->select($qb->expr()->count('b'))
            ->where("b.currentPlace != 'backuped'")
            ->andWhere('b.backupConfiguration = :backupConfiguration')
            ->andWhere('b.id != :currentBackup')
            ->setParameter('backupConfiguration', $backup->getBackupConfiguration())
            ->setParameter('currentBackup', $backup->getId());

        if (null !== $lastSuccessBackup) {
            $qb->andWhere('b.createdAt > :lastSuccessDate')
                ->setParameter('lastSuccessDate', $lastSuccessBackup->getCreatedAt());
        }

        return $qb->getQuery()->getSingleScalarResult();
    }

    public function findLatestSuccessful(BackupConfiguration $backupConfiguration): ?Backup
    {
        /* @var ?Backup */
        return $this->createQueryBuilder('b')
            ->where("b.currentPlace = 'backuped'")
            ->andWhere('b.backupConfiguration = :backupConfiguration')
            ->setParameter('backupConfiguration', $backupConfiguration)
            ->orderBy('b.id', SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    // /**
    //  * @return Backup[] Returns an array of Backup objects
    //  */
    /*
    public function findByExampleField($value)
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.exampleField = :val')
            ->setParameter('val', $value)
            ->orderBy('b.id', SortDirection::Ascending)
            ->setMaxResults(10)
            ->getQuery()
            ->getResult()
        ;
    }
    */

    /*
    public function findOneBySomeField($value): ?Backup
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.exampleField = :val')
            ->setParameter('val', $value)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
    */
}
