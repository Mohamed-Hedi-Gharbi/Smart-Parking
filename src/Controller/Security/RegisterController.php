<?php

namespace App\Controller\Security;

use App\Entity\User;
use App\Service\AuthService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class RegisterController extends AbstractController
{
    private AuthService $authService;
    private ValidatorInterface $validator;

    public function __construct(
        AuthService $authService,
        ValidatorInterface $validator
    ) {
        $this->authService = $authService;
        $this->validator = $validator;
    }

    /**
     * Page d'inscription
     * 
    */
    #[Route("/register", name: "app_register", methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        // Si l'utilisateur est déjà connecté, le rediriger
        if ($this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        if ($request->isMethod('POST')) {
            return $this->handleRegistration($request);
        }

        return $this->render('security/register.html.twig', [
            'errors' => []
        ]);
    }

    /**
     * Traiter la soumission du formulaire d'inscription
     */
    private function handleRegistration(Request $request): Response
    {
        $errors = [];
        $data = $request->request->all();

        // Validation des champs
        if (empty($data['email'])) {
            $errors['email'] = 'L\'email est requis';
        }

        if (empty($data['password'])) {
            $errors['password'] = 'Le mot de passe est requis';
        }

        if (empty($data['password_confirm'])) {
            $errors['password_confirm'] = 'La confirmation du mot de passe est requise';
        }

        if (!empty($data['password']) && !empty($data['password_confirm'])) {
            if ($data['password'] !== $data['password_confirm']) {
                $errors['password'] = 'Les mots de passe ne correspondent pas';
            }
        }

        if (empty($data['firstName'])) {
            $errors['firstName'] = 'Le prénom est requis';
        }

        if (empty($data['lastName'])) {
            $errors['lastName'] = 'Le nom est requis';
        }

        if (!empty($errors)) {
            return $this->render('security/register.html.twig', [
                'errors' => $errors,
                'data' => $data
            ]);
        }

        try {
            $user = $this->authService->register(
                email: $data['email'],
                password: $data['password'],
                firstName: $data['firstName'],
                lastName: $data['lastName'],
                phone: $data['phone'] ?? null
            );

            $this->addFlash('success', 'Inscription réussie! Veuillez vérifier votre email pour confirmer votre compte.');

            return $this->redirectToRoute('app_login');
        } catch (\Exception $e) {
            $this->addFlash('error', $e->getMessage());
            
            return $this->render('security/register.html.twig', [
                'errors' => ['general' => $e->getMessage()],
                'data' => $data
            ]);
        }
    }

    /**
     * Vérifier l'adresse email avec token
     * 
    */
    #[Route("/verify-email/{token}", name: "app_verify_email", methods: ['GET'])]
    public function verifyEmail(string $token): Response
    {
        try {
            $verified = $this->authService->verifyEmail($token);

            if ($verified) {
                $this->addFlash('success', 'Votre email a été vérifié avec succès! Vous pouvez maintenant vous connecter.');
                return $this->redirectToRoute('app_login');
            }
        } catch (\Exception $e) {
            $this->addFlash('error', 'Erreur lors de la vérification de l\'email');
        }

        return $this->redirectToRoute('app_register');
    }

    /**
     * API - Inscription (JSON)
     * 
    */
    #[Route("/api/register", name: "api_register", methods: ['POST'])]
    public function apiRegister(Request $request): Response
    {
        try {
            $data = json_decode($request->getContent(), true);

            if (!$data) {
                return $this->json([
                    'error' => 'Données invalides'
                ], Response::HTTP_BAD_REQUEST);
            }

            // Validation
            $errors = [];
            
            if (empty($data['email'])) {
                $errors['email'] = 'L\'email est requis';
            }
            if (empty($data['password'])) {
                $errors['password'] = 'Le mot de passe est requis';
            }
            if (empty($data['firstName'])) {
                $errors['firstName'] = 'Le prénom est requis';
            }
            if (empty($data['lastName'])) {
                $errors['lastName'] = 'Le nom est requis';
            }

            if (!empty($errors)) {
                return $this->json([
                    'success' => false,
                    'errors' => $errors
                ], Response::HTTP_BAD_REQUEST);
            }

            $user = $this->authService->register(
                email: $data['email'],
                password: $data['password'],
                firstName: $data['firstName'],
                lastName: $data['lastName'],
                phone: $data['phone'] ?? null
            );

            return $this->json([
                'success' => true,
                'message' => 'Inscription réussie',
                'user' => [
                    'id' => $user->getId(),
                    'email' => $user->getEmail(),
                    'firstName' => $user->getFirstName(),
                    'lastName' => $user->getLastName(),
                ]
            ], Response::HTTP_CREATED);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Demander la réinitialisation du mot de passe
     * 
    */
    #[Route("/forgot-password", name: "app_forgot_password", methods: ['GET', 'POST'])]
    public function forgotPassword(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            $email = $request->request->get('email');

            if (empty($email)) {
                $this->addFlash('error', 'L\'email est requis');
                return $this->redirectToRoute('app_forgot_password');
            }

            try {
                $this->authService->requestPasswordReset($email);
                $this->addFlash('success', 'Si cet email existe, vous recevrez un lien de réinitialisation');
                return $this->redirectToRoute('app_login');
            } catch (\Exception $e) {
                $this->addFlash('error', 'Une erreur est survenue');
            }
        }

        return $this->render('security/forgot_password.html.twig');
    }

    /**
     * Réinitialiser le mot de passe
     * 
    */
    #[Route("/reset-password/{token}", name: "app_reset_password", methods: ['GET', 'POST'])]
    public function resetPassword(string $token, Request $request): Response
    {
        if ($request->isMethod('POST')) {
            $password = $request->request->get('password');
            $passwordConfirm = $request->request->get('password_confirm');

            $errors = [];

            if (empty($password)) {
                $errors['password'] = 'Le mot de passe est requis';
            }

            if (empty($passwordConfirm)) {
                $errors['password_confirm'] = 'La confirmation est requise';
            }

            if (!empty($password) && !empty($passwordConfirm) && $password !== $passwordConfirm) {
                $errors['password'] = 'Les mots de passe ne correspondent pas';
            }

            if (!empty($errors)) {
                return $this->render('security/reset_password.html.twig', [
                    'token' => $token,
                    'errors' => $errors
                ]);
            }

            try {
                $this->authService->resetPassword($token, $password);
                $this->addFlash('success', 'Votre mot de passe a été réinitialisé. Vous pouvez maintenant vous connecter.');
                return $this->redirectToRoute('app_login');
            } catch (\Exception $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->render('security/reset_password.html.twig', [
            'token' => $token
        ]);
    }
}