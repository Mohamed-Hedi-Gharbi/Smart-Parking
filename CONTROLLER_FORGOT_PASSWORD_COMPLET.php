<?php

namespace App\Controller;

use App\Service\EmailService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class SecurityController extends AbstractController
{
    #[Route('/forgot-password', name: 'app_forgot_password')]
    public function forgotPassword(
        Request $request,
        EntityManagerInterface $entityManager,
        EmailService $emailService
    ): Response {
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
                $userRepository = $entityManager->getRepository(\App\Entity\User::class);
                $user = $userRepository->findOneBy(['email' => $email]);
                
                if (!$user) {
                    $errors['email'] = 'Aucun compte trouvé avec cette adresse email';
                } else {
                    // Générer un token de réinitialisation
                    $resetToken = bin2hex(random_bytes(32));
                    
                    // Sauvegarder le token dans la base de données
                    $user->setResetToken($resetToken);
                    $user->setResetTokenExpiresAt(new \DateTime('+1 hour'));
                    $entityManager->flush();
                    
                    // Envoyer l'email
                    $emailSent = $emailService->sendPasswordResetEmail(
                        $user->getEmail(),
                        $user->getFirstName() . ' ' . $user->getLastName(),
                        $resetToken
                    );
                    
                    if ($emailSent) {
                        $this->addFlash('success', 'Un email vous a été envoyé avec les instructions pour réinitialiser votre mot de passe.');
                        return $this->redirectToRoute('app_login');
                    } else {
                        $errors['email'] = 'Erreur lors de l\'envoi de l\'email. Veuillez réessayer.';
                    }
                }
            }
        }
        
        return $this->render('security/forgot_password.html.twig', [
            'errors' => $errors,
        ]);
    }
    
    #[Route('/reset-password/{token}', name: 'app_reset_password')]
    public function resetPassword(
        Request $request,
        string $token,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher
    ): Response {
        // Chercher l'utilisateur avec ce token
        $userRepository = $entityManager->getRepository(\App\Entity\User::class);
        $user = $userRepository->findOneBy(['resetToken' => $token]);
        
        // Vérifier si le token est valide
        if (!$user || $user->getResetTokenExpiresAt() < new \DateTime()) {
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
                // Hasher le nouveau mot de passe
                $hashedPassword = $passwordHasher->hashPassword($user, $password);
                $user->setPassword($hashedPassword);
                
                // Supprimer le token
                $user->setResetToken(null);
                $user->setResetTokenExpiresAt(null);
                
                $entityManager->flush();
                
                $this->addFlash('success', 'Votre mot de passe a été réinitialisé avec succès !');
                return $this->redirectToRoute('app_login');
            }
        }
        
        return $this->render('security/reset_password.html.twig', [
            'token' => $token,
            'errors' => $errors,
        ]);
    }
}
