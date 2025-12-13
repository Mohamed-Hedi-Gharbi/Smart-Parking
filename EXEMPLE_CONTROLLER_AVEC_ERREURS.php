<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils, Request $request): Response
    {
        // Récupérer l'erreur de connexion s'il y en a une
        $error = $authenticationUtils->getLastAuthenticationError();
        
        // Dernier nom d'utilisateur saisi
        $lastUsername = $authenticationUtils->getLastUsername();
        
        // Tableau d'erreurs pour les champs individuels
        $errors = [];
        
        // Si formulaire soumis, valider les champs
        if ($request->isMethod('POST')) {
            $email = $request->request->get('email');
            $password = $request->request->get('password');
            
            // Validation de l'email
            if (empty($email)) {
                $errors['email'] = 'L\'adresse email est requise';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'L\'adresse email n\'est pas valide';
            }
            
            // Validation du mot de passe
            if (empty($password)) {
                $errors['password'] = 'Le mot de passe est requis';
            } elseif (strlen($password) < 6) {
                $errors['password'] = 'Le mot de passe doit contenir au moins 6 caractères';
            }
        }
        
        return $this->render('security/login.html.twig', [
            'last_username' => $lastUsername,
            'error' => $error,
            'errors' => $errors, // ← IMPORTANT: Passer le tableau d'erreurs
        ]);
    }
    
    #[Route('/register', name: 'app_register')]
    public function register(Request $request): Response
    {
        $errors = [];
        $data = [];
        
        if ($request->isMethod('POST')) {
            // Récupérer les données du formulaire
            $data = [
                'firstName' => $request->request->get('firstName'),
                'lastName' => $request->request->get('lastName'),
                'email' => $request->request->get('email'),
                'phone' => $request->request->get('phone'),
            ];
            
            // Validation du prénom
            if (empty($data['firstName'])) {
                $errors['firstName'] = 'Le prénom est requis';
            } elseif (strlen($data['firstName']) < 2) {
                $errors['firstName'] = 'Le prénom doit contenir au moins 2 caractères';
            }
            
            // Validation du nom
            if (empty($data['lastName'])) {
                $errors['lastName'] = 'Le nom est requis';
            } elseif (strlen($data['lastName']) < 2) {
                $errors['lastName'] = 'Le nom doit contenir au moins 2 caractères';
            }
            
            // Validation de l'email
            if (empty($data['email'])) {
                $errors['email'] = 'L\'adresse email est requise';
            } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'L\'adresse email n\'est pas valide';
            }
            // TODO: Vérifier si l'email existe déjà dans la base de données
            // else {
            //     $existingUser = $userRepository->findOneBy(['email' => $data['email']]);
            //     if ($existingUser) {
            //         $errors['email'] = 'Cette adresse email est déjà utilisée';
            //     }
            // }
            
            // Validation du téléphone (optionnel)
            if (!empty($data['phone']) && !preg_match('/^[0-9+\s\-()]+$/', $data['phone'])) {
                $errors['phone'] = 'Le numéro de téléphone n\'est pas valide';
            }
            
            // Validation du mot de passe
            $password = $request->request->get('password');
            $passwordConfirm = $request->request->get('password_confirm');
            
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
            
            // Validation de la confirmation du mot de passe
            if (empty($passwordConfirm)) {
                $errors['password_confirm'] = 'La confirmation du mot de passe est requise';
            } elseif ($password !== $passwordConfirm) {
                $errors['password_confirm'] = 'Les mots de passe ne correspondent pas';
            }
            
            // Si pas d'erreurs, créer l'utilisateur
            if (empty($errors)) {
                // TODO: Créer l'utilisateur dans la base de données
                // $user = new User();
                // $user->setFirstName($data['firstName']);
                // $user->setLastName($data['lastName']);
                // $user->setEmail($data['email']);
                // $user->setPhone($data['phone']);
                // $user->setPassword($passwordHasher->hashPassword($user, $password));
                // $entityManager->persist($user);
                // $entityManager->flush();
                
                $this->addFlash('success', 'Votre compte a été créé avec succès !');
                return $this->redirectToRoute('app_login');
            }
        }
        
        return $this->render('security/register.html.twig', [
            'errors' => $errors, // ← IMPORTANT: Passer le tableau d'erreurs
            'data' => $data,     // ← IMPORTANT: Passer les données pour garder les valeurs
        ]);
    }
    
    #[Route('/forgot-password', name: 'app_forgot_password')]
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
            }
            // TODO: Vérifier si l'email existe dans la base de données
            // else {
            //     $user = $userRepository->findOneBy(['email' => $email]);
            //     if (!$user) {
            //         $errors['email'] = 'Aucun compte trouvé avec cette adresse email';
            //     }
            // }
            
            // Si pas d'erreurs, envoyer l'email
            if (empty($errors)) {
                // TODO: Générer un token et envoyer l'email
                // $token = bin2hex(random_bytes(32));
                // $user->setResetToken($token);
                // $user->setResetTokenExpiresAt(new \DateTime('+1 hour'));
                // $entityManager->flush();
                // $emailService->sendPasswordResetEmail($user, $token);
                
                $this->addFlash('success', 'Un email vous a été envoyé avec les instructions pour réinitialiser votre mot de passe.');
                return $this->redirectToRoute('app_login');
            }
        }
        
        return $this->render('security/forgot_password.html.twig', [
            'errors' => $errors, // ← IMPORTANT: Passer le tableau d'erreurs
        ]);
    }
    
    #[Route('/reset-password/{token}', name: 'app_reset_password')]
    public function resetPassword(Request $request, string $token): Response
    {
        $errors = [];
        
        // TODO: Vérifier la validité du token
        // $user = $userRepository->findOneBy(['resetToken' => $token]);
        // if (!$user || $user->getResetTokenExpiresAt() < new \DateTime()) {
        //     $this->addFlash('error', 'Le lien de réinitialisation est invalide ou a expiré.');
        //     return $this->redirectToRoute('app_forgot_password');
        // }
        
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
                // TODO: Mettre à jour le mot de passe
                // $user->setPassword($passwordHasher->hashPassword($user, $password));
                // $user->setResetToken(null);
                // $user->setResetTokenExpiresAt(null);
                // $entityManager->flush();
                
                $this->addFlash('success', 'Votre mot de passe a été réinitialisé avec succès !');
                return $this->redirectToRoute('app_login');
            }
        }
        
        return $this->render('security/reset_password.html.twig', [
            'token' => $token,
            'errors' => $errors, // ← IMPORTANT: Passer le tableau d'erreurs
        ]);
    }
    
    #[Route('/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }
}
