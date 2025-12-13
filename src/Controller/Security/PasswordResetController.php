<?php

namespace App\Controller\Security;

use App\Entity\User;
use App\Service\EmailService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Psr\Log\LoggerInterface;

class PasswordResetController extends AbstractController
{
    private EntityManagerInterface $entityManager;
    private EmailService $emailService;
    private LoggerInterface $logger;

    public function __construct(
        EntityManagerInterface $entityManager,
        EmailService $emailService,
        LoggerInterface $logger
    ) {
        $this->entityManager = $entityManager;
        $this->emailService = $emailService;
        $this->logger = $logger;
    }

    /**
     * Page "Mot de passe oublié"
     */
    #[Route('/forgot-password', name: 'app_forgot_password', methods: ['GET', 'POST'])]
    public function forgotPassword(Request $request): Response
    {
        $errors = [];
        
        if ($request->isMethod('POST')) {
            $email = $request->request->get('email');
            
            // Validation de l'email
            if (empty($email)) {
                $errors['email'] = 'L\'adresse email est requise';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'L\'adresse email n\'est pas valide';
            } else {
                // Chercher l'utilisateur dans la base de données
                $userRepository = $this->entityManager->getRepository(User::class);
                $user = $userRepository->findOneBy(['email' => $email]);
                
                if (!$user) {
                    // Pour la sécurité, on ne dit pas si l'email existe ou non
                    // On affiche le même message de succès
                    $this->logger->warning('Tentative de réinitialisation pour email inexistant', ['email' => $email]);
                } else {
                    try {
                        // Générer un token de réinitialisation
                        $resetToken = bin2hex(random_bytes(32));
                        
                        // Sauvegarder le token dans la base de données
                        $user->setResetToken($resetToken);
                        $user->setResetTokenExpiresAt(new \DateTime('+1 hour'));
                        $this->entityManager->flush();
                        
                        $this->logger->info('Token de réinitialisation généré', [
                            'email' => $email,
                            'token' => substr($resetToken, 0, 10) . '...'
                        ]);
                        
                        // Envoyer l'email
                        $emailSent = $this->emailService->sendPasswordResetEmail(
                            $user->getEmail(),
                            $user->getFirstName() . ' ' . $user->getLastName(),
                            $resetToken
                        );
                        
                        if (!$emailSent) {
                            $this->logger->error('Échec de l\'envoi de l\'email de réinitialisation', ['email' => $email]);
                            $errors['email'] = 'Erreur lors de l\'envoi de l\'email. Veuillez réessayer.';
                        }
                    } catch (\Exception $e) {
                        $this->logger->error('Erreur lors de la génération du token', [
                            'email' => $email,
                            'error' => $e->getMessage()
                        ]);
                        $errors['email'] = 'Une erreur est survenue. Veuillez réessayer.';
                    }
                }
                
                // Si pas d'erreurs, afficher le message de succès et rediriger
                if (empty($errors)) {
                    $this->addFlash('success', 'Si cet email existe, vous recevrez un lien de réinitialisation dans quelques instants.');
                    return $this->redirectToRoute('app_login');
                }
            }
        }
        
        return $this->render('security/forgot_password.html.twig', [
            'errors' => $errors,
        ]);
    }
    
    /**
     * Page de réinitialisation du mot de passe (avec token)
     */
    #[Route('/reset-password/{token}', name: 'app_reset_password', methods: ['GET', 'POST'])]
    public function resetPassword(
        Request $request,
        string $token,
        UserPasswordHasherInterface $passwordHasher
    ): Response {
        // Chercher l'utilisateur avec ce token
        $userRepository = $this->entityManager->getRepository(User::class);
        $user = $userRepository->findOneBy(['resetToken' => $token]);
        
        // Vérifier si le token est valide
        if (!$user || $user->getResetTokenExpiresAt() < new \DateTime()) {
            $this->logger->warning('Tentative d\'utilisation d\'un token invalide ou expiré', ['token' => substr($token, 0, 10) . '...']);
            $this->addFlash('error', 'Le lien de réinitialisation est invalide ou a expiré.');
            return $this->redirectToRoute('app_forgot_password');
        }
        
        $errors = [];
        
        if ($request->isMethod('POST')) {
            $password = $request->request->get('password');
            $passwordConfirm = $request->request->get('password_confirm');
            
            // Validation du mot de passe
            if (empty($password)) {
                $errors['password'] = 'Le mot de passe est requis';
            } elseif (strlen($password) < 8) {
                $errors['password'] = 'Le mot de passe doit contenir au moins 8 caractères';
            } elseif (!preg_match('/[A-Z]/', $password)) {
                $errors['password'] = 'Le mot de passe doit contenir au moins une majuscule';
            } elseif (!preg_match('/[a-z]/', $password)) {
                $errors['password'] = 'Le mot de passe doit contenir au moins une minuscule';
            } elseif (!preg_match('/[0-9]/', $password)) {
                $errors['password'] = 'Le mot de passe doit contenir au moins un chiffre';
            }
            
            // Validation de la confirmation
            if (empty($passwordConfirm)) {
                $errors['password_confirm'] = 'La confirmation du mot de passe est requise';
            } elseif ($password !== $passwordConfirm) {
                $errors['password_confirm'] = 'Les mots de passe ne correspondent pas';
            }
            
            // Si pas d'erreurs, mettre à jour le mot de passe
            if (empty($errors)) {
                try {
                    // Hasher le nouveau mot de passe
                    $hashedPassword = $passwordHasher->hashPassword($user, $password);
                    $user->setPassword($hashedPassword);
                    
                    // Supprimer le token
                    $user->setResetToken(null);
                    $user->setResetTokenExpiresAt(null);
                    
                    $this->entityManager->flush();
                    
                    $this->logger->info('Mot de passe réinitialisé avec succès', ['email' => $user->getEmail()]);
                    
                    $this->addFlash('success', 'Votre mot de passe a été réinitialisé avec succès ! Vous pouvez maintenant vous connecter.');
                    return $this->redirectToRoute('app_login');
                } catch (\Exception $e) {
                    $this->logger->error('Erreur lors de la réinitialisation du mot de passe', [
                        'email' => $user->getEmail(),
                        'error' => $e->getMessage()
                    ]);
                    $errors['password'] = 'Une erreur est survenue. Veuillez réessayer.';
                }
            }
        }
        
        return $this->render('security/reset_password.html.twig', [
            'token' => $token,
            'errors' => $errors,
        ]);
    }
}
