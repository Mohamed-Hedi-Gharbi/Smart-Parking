<?php

namespace App\Controller\Security;

use App\Entity\User;
use App\Service\AuthService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class LoginController extends AbstractController
{
    private AuthenticationUtils $authenticationUtils;
    private AuthService $authService;

    public function __construct(
        AuthenticationUtils $authenticationUtils,
        AuthService $authService
    ) {
        $this->authenticationUtils = $authenticationUtils;
        $this->authService = $authService;
    }

    /**
     * Page de connexion
     * 
    */
    #[Route("/login", name: "app_login", methods: ['GET', 'POST'])]
    public function login(Request $request): Response
    {
        // Récupérer le dernier erreur d'authentification s'il y en a une
        $error = $this->authenticationUtils->getLastAuthenticationError();
        
        // Dernier email saisi par l'utilisateur
        $lastUsername = $this->authenticationUtils->getLastUsername();

        // Si l'utilisateur est déjà connecté, le rediriger vers le dashboard
        if ($this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $lastUsername,
            'error' => $error,
        ]);
    }

    /**
     * Endpoint de redirection après connexion réussie
     * Géré par Symfony Security
     * 
    */
    #[Route("/login/check", name: "security_check")]
    public function securityCheck(): Response
    {
        // Cette route est gérée par Symfony Security
        // Ne devrait jamais atteindre ce point
        throw new \LogicException('This code should not be reached!');
    }

    /**
     * Enregistrer le dernier accès de l'utilisateur
     * 
    */
    #[Route("/api/login-record", name: "api_login_record", methods: ['POST'])]
    public function recordLogin(Request $request): Response
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return $this->json(['error' => 'Not authenticated'], Response::HTTP_UNAUTHORIZED);
        }

        try {
            $this->authService->recordLastLogin($user);

            return $this->json([
                'success' => true,
                'message' => 'Connexion enregistrée',
                'user' => [
                    'id' => $user->getId(),
                    'email' => $user->getEmail(),
                    'roles' => $user->getRoles(),
                ]
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de l\'enregistrement de la connexion'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Vérifier si l'utilisateur est connecté
     * 
    */
    #[Route("/api/check-auth", name: "api_check_auth", methods: ['GET'])]
    public function checkAuth(): Response
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return $this->json([
                'authenticated' => false,
                'user' => null
            ]);
        }

        return $this->json([
            'authenticated' => true,
            'user' => [
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                'roles' => $user->getRoles(),
                'isActive' => $user->isActive(),
            ]
        ]);
    }
}