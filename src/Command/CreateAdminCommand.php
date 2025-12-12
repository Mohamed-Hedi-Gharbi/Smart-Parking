<?php

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-admin',
    description: 'Créer un utilisateur administrateur',
)]
class CreateAdminCommand extends Command
{
    private EntityManagerInterface $entityManager;
    private UserPasswordHasherInterface $passwordHasher;
    private UserRepository $userRepository;

    public function __construct(
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        UserRepository $userRepository
    ) {
        parent::__construct();
        $this->entityManager = $entityManager;
        $this->passwordHasher = $passwordHasher;
        $this->userRepository = $userRepository;
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::OPTIONAL, 'Email de l\'administrateur')
            ->addArgument('password', InputArgument::OPTIONAL, 'Mot de passe')
            ->setHelp('Cette commande crée un utilisateur avec le rôle ROLE_ADMIN')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Récupérer l'email
        $email = $input->getArgument('email');
        if (!$email) {
            $question = new Question('Email de l\'admin: ');
            $email = $io->askQuestion($question);
        }

        // Vérifier si l'utilisateur existe déjà
        $existingUser = $this->userRepository->findOneBy(['email' => $email]);
        if ($existingUser) {
            $io->warning("L'utilisateur $email existe déjà !");
            
            $addAdminRole = $io->confirm('Voulez-vous ajouter le rôle ROLE_ADMIN ?', true);
            if ($addAdminRole) {
                if (!in_array('ROLE_ADMIN', $existingUser->getRoles())) {
                    $existingUser->addRole('ROLE_ADMIN');
                    $this->entityManager->persist($existingUser);
                    $this->entityManager->flush();
                    $io->success("Rôle ROLE_ADMIN ajouté à $email");
                } else {
                    $io->info("L'utilisateur $email a déjà le rôle ROLE_ADMIN");
                }
            }
            
            return Command::SUCCESS;
        }

        // Récupérer le mot de passe
        $password = $input->getArgument('password');
        if (!$password) {
            $question = new Question('Mot de passe: ');
            $question->setHidden(true);
            $question->setHiddenFallback(false);
            $password = $io->askQuestion($question);
        }

        // Créer l'utilisateur
        $user = new User();
        $user->setEmail($email);
        $user->setFirstName('Admin');
        $user->setLastName('System');
        $user->setRoles(['ROLE_USER', 'ROLE_ADMIN']);
        $user->setIsActive(true);
        $user->setEmailVerified(true);

        // Hasher le mot de passe
        $hashedPassword = $this->passwordHasher->hashPassword($user, $password);
        $user->setPassword($hashedPassword);

        // Sauvegarder
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success([
            'Utilisateur administrateur créé avec succès !',
            "Email: $email",
            'Rôles: ROLE_USER, ROLE_ADMIN'
        ]);

        return Command::SUCCESS;
    }
}
