<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:create-admin')]
class CreateAdminCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hasher
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $existing = $this->em->getRepository(User::class)
            ->findOneBy(['email' => 'adminalexnono1@gmail.com']);

        if ($existing) {
            $output->writeln('⚠️  Admin existe déjà.');
            return Command::SUCCESS;
        }

        $user = new User();
        $user->setEmail('adminalexnono1@gmail.com');
        $user->setNom('Admin');
        $user->setPrenom('Super');
        $user->setRole('admin');
        $user->setStatut('actif');
        $user->setEstVerifie(true);
        $user->setPassword(
            $this->hasher->hashPassword($user, 'Alexnono123!')
        );

        $this->em->persist($user);
        $this->em->flush();

        $output->writeln('✅ Admin créé avec succès !');
        $output->writeln('📧 Email    : [EMAIL_ADDRESS]');
        $output->writeln('🔑 Password : Alexnono123!');

        return Command::SUCCESS;
    }
}