<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:fix-user-roles',
    description: 'Corrige les rôles d\'un utilisateur en s\'assurant qu\'il a au moins ROLE_USER',
)]
class FixUserRolesCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::OPTIONAL, 'Email de l\'utilisateur (optionnel: si non fourni, corrige tous les utilisateurs sans rôle)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = $input->getArgument('email');

        $userRepository = $this->entityManager->getRepository(User::class);

        if ($email) {
            // Corriger un utilisateur spécifique
            $user = $userRepository->findOneBy(['email' => $email]);

            if (!$user) {
                $io->error('Aucun utilisateur trouvé avec cet email!');
                return Command::FAILURE;
            }

            $this->fixUserRoles($user, $io);
        } else {
            // Corriger tous les utilisateurs sans rôle
            $users = $userRepository->findAll();
            $fixedCount = 0;

            foreach ($users as $user) {
                if ($this->fixUserRoles($user, $io)) {
                    $fixedCount++;
                }
            }

            if ($fixedCount > 0) {
                $io->success("$fixedCount utilisateur(s) corrigé(s)");
            } else {
                $io->info('Aucun utilisateur à corriger');
            }
        }

        return Command::SUCCESS;
    }

    private function fixUserRoles(User $user, SymfonyStyle $io): bool
    {
        // Récupérer les rôles actuels (peut être null si non initialisé en base)
        $roles = $user->getRoles();
        
        // Vérifier si l'utilisateur a au moins ROLE_USER
        if (!in_array('ROLE_USER', $roles)) {
            $roles[] = 'ROLE_USER';
            $user->setRoles($roles);
            $this->entityManager->flush();
            $io->success('Le rôle ROLE_USER a été ajouté à ' . $user->getEmail());
            return true;
        }

        $io->info($user->getEmail() . ' a déjà le rôle ROLE_USER');
        return false;
    }
}

