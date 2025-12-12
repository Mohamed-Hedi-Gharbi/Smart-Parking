<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Exception;

/**
 * Service d'authentification et gestion des utilisateurs
 * 
 * Responsabilités:
 * - Inscription d'utilisateurs
 * - Vérification d'email
 * - Gestion des tokens de réinitialisation
 * - Validation des credentials
 */
class AuthService
{
    private UserRepository $userRepository;
    private UserPasswordHasherInterface $passwordHasher;
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;
    private string $appName;

    public function __construct(
        UserRepository $userRepository,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger,
        string $appName = 'Smart Parking'
    ) {
        $this->userRepository = $userRepository;
        $this->passwordHasher = $passwordHasher;
        $this->entityManager = $entityManager;
        $this->logger = $logger;
        $this->appName = $appName;
    }

    /**
     * Enregistrer un nouvel utilisateur
     * 
     * @throws Exception
     */
    public function register(
        string $email,
        string $password,
        string $firstName,
        string $lastName,
        ?string $phone = null
    ): User {
        try {
            // Vérifier si l'utilisateur existe déjà
            if ($this->userRepository->findByEmail($email)) {
                throw new Exception('Cet email est déjà utilisé');
            }

            // Valider le mot de passe
            $this->validatePassword($password);

            // Créer le nouvel utilisateur
            $user = new User();
            $user->setEmail($email);
            $user->setFirstName(trim($firstName));
            $user->setLastName(trim($lastName));
            $user->setPhone($phone);
            $user->setRoles(['ROLE_USER']);
            $user->setIsActive(true);

            // Hasher le mot de passe
            $hashedPassword = $this->passwordHasher->hashPassword($user, $password);
            $user->setPassword($hashedPassword);

            // Générer un token de vérification d'email
            $verificationToken = $this->generateVerificationToken();
            $user->setEmailVerificationToken($verificationToken);

            // Persister l'utilisateur
            $this->entityManager->persist($user);
            $this->entityManager->flush();

            $this->logger->info('Nouvel utilisateur enregistré', ['email' => $email]);

            return $user;
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de l\'enregistrement', [
                'email' => $email,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Vérifier l'email avec le token
     */
    public function verifyEmail(string $token): bool
    {
        try {
            $user = $this->userRepository->findOneBy(['emailVerificationToken' => $token]);

            if (!$user) {
                throw new Exception('Token de vérification invalide ou expiré');
            }

            $user->setEmailVerified(true);
            $user->setEmailVerificationToken(null);

            $this->entityManager->persist($user);
            $this->entityManager->flush();

            $this->logger->info('Email vérifié avec succès', ['userId' => $user->getId()]);

            return true;
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la vérification d\'email', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Mettre à jour le dernier accès de l'utilisateur
     */
    public function recordLastLogin(User $user): void
    {
        try {
            $user->setLastLoginAt(new \DateTimeImmutable());
            $this->entityManager->persist($user);
            $this->entityManager->flush();

            $this->logger->info('Dernier accès enregistré', ['userId' => $user->getId()]);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de l\'enregistrement du dernier accès', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Changer le mot de passe d'un utilisateur
     * 
     * @throws Exception
     */
    public function changePassword(User $user, string $oldPassword, string $newPassword): bool
    {
        try {
            // Vérifier l'ancien mot de passe
            if (!$this->passwordHasher->isPasswordValid($user, $oldPassword)) {
                throw new Exception('L\'ancien mot de passe est incorrect');
            }

            // Valider le nouveau mot de passe
            $this->validatePassword($newPassword);

            // S'assurer que les mots de passe sont différents
            if ($oldPassword === $newPassword) {
                throw new Exception('Le nouveau mot de passe doit être différent de l\'ancien');
            }

            // Hasher et mettre à jour
            $hashedPassword = $this->passwordHasher->hashPassword($user, $newPassword);
            $user->setPassword($hashedPassword);

            $this->entityManager->persist($user);
            $this->entityManager->flush();

            $this->logger->info('Mot de passe changé avec succès', ['userId' => $user->getId()]);

            return true;
        } catch (Exception $e) {
            $this->logger->error('Erreur lors du changement de mot de passe', [
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Réinitialiser le mot de passe (flux oublié)
     */
    public function requestPasswordReset(string $email): bool
    {
        try {
            $user = $this->userRepository->findByEmail($email);

            // Pour des raisons de sécurité, on ne dit pas si l'email existe ou non
            if (!$user) {
                $this->logger->warning('Tentative de réinitialisation avec email inexistant', ['email' => $email]);
                return true;
            }

            // Générer un token de réinitialisation
            $resetToken = $this->generateVerificationToken();
            $user->setEmailVerificationToken($resetToken);

            $this->entityManager->persist($user);
            $this->entityManager->flush();

            $this->logger->info('Email de réinitialisation de mot de passe envoyé', ['userId' => $user->getId()]);

            return true;
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la demande de réinitialisation', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Réinitialiser le mot de passe avec le token
     */
    public function resetPassword(string $token, string $newPassword): bool
    {
        try {
            $user = $this->userRepository->findOneBy(['emailVerificationToken' => $token]);

            if (!$user) {
                throw new Exception('Token de réinitialisation invalide ou expiré');
            }

            // Valider le nouveau mot de passe
            $this->validatePassword($newPassword);

            // Hasher et mettre à jour
            $hashedPassword = $this->passwordHasher->hashPassword($user, $newPassword);
            $user->setPassword($hashedPassword);
            $user->setEmailVerificationToken(null);

            $this->entityManager->persist($user);
            $this->entityManager->flush();

            $this->logger->info('Mot de passe réinitialisé avec succès', ['userId' => $user->getId()]);

            return true;
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la réinitialisation du mot de passe', [
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Désactiver un compte utilisateur
     */
    public function deactivateAccount(User $user): void
    {
        try {
            $user->setIsActive(false);
            $this->entityManager->persist($user);
            $this->entityManager->flush();

            $this->logger->info('Compte désactivé', ['userId' => $user->getId()]);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la désactivation du compte', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Mettre à jour le profil utilisateur
     */
    public function updateProfile(
        User $user,
        string $firstName,
        string $lastName,
        ?string $phone = null
    ): User {
        try {
            $user->setFirstName(trim($firstName));
            $user->setLastName(trim($lastName));
            $user->setPhone($phone);
            $user->setUpdatedAt(new \DateTimeImmutable());

            $this->entityManager->persist($user);
            $this->entityManager->flush();

            $this->logger->info('Profil utilisateur mis à jour', ['userId' => $user->getId()]);

            return $user;
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la mise à jour du profil', [
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Valider la force du mot de passe
     * 
     * Exigences:
     * - Au moins 8 caractères
     * - Au moins une majuscule
     * - Au moins une minuscule
     * - Au moins un chiffre
     * - Au moins un caractère spécial
     * 
     * @throws Exception
     */
    private function validatePassword(string $password): void
    {
        if (strlen($password) < 8) {
            throw new Exception('Le mot de passe doit contenir au moins 8 caractères');
        }

        if (!preg_match('/[A-Z]/', $password)) {
            throw new Exception('Le mot de passe doit contenir au moins une majuscule');
        }

        if (!preg_match('/[a-z]/', $password)) {
            throw new Exception('Le mot de passe doit contenir au moins une minuscule');
        }

        if (!preg_match('/[0-9]/', $password)) {
            throw new Exception('Le mot de passe doit contenir au moins un chiffre');
        }

        if (!preg_match('/[!@#$%^&*()_+\-=\[\]{};:\'",.<>?\/\\|`~]/', $password)) {
            throw new Exception('Le mot de passe doit contenir au moins un caractère spécial');
        }
    }

    /**
     * Générer un token de vérification sécurisé
     */
    private function generateVerificationToken(): string
    {
        return bin2hex(random_bytes(32));
    }
}