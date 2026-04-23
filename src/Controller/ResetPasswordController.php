<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\ChangePasswordFormType;
use App\Form\ResetPasswordRequestFormType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\Controller\ResetPasswordControllerTrait;
use SymfonyCasts\Bundle\ResetPassword\Generator\RandomResetPasswordTokenGenerator;
use SymfonyCasts\Bundle\ResetPassword\Persistence\ResetPasswordTokenRepositoryInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * Contrôleur pour la fonctionnalité "Mot de passe oublié".
 */
class ResetPasswordController extends AbstractController
{
    #[Route('/reset-password', name: 'app_forgotten_password')]
    public function request(Request $request, MailerInterface $mailer, UserRepository $userRepository, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(ResetPasswordRequestFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $email = $form->get('email')->getData();
            $user = $userRepository->findOneByEmail($email);

            // Ne pas révéler si l'email existe ou non
            if ($user) {
                $this->setResetToken($user, $entityManager);
                $this->sendResetEmail($mailer, $user);
            }

            $this->addFlash('reset_password_request', 'Si un compte existe avec cette adresse email, vous recevrez un lien pour réinitialiser votre mot de passe.');

            return $this->redirectToRoute('app_login');
        }

        return $this->render('reset_password/request.html.twig', [
            'requestForm' => $form->createView(),
        ]);
    }

    #[Route('/reset-password/{token}', name: 'app_reset_password')]
    public function reset(Request $request, UserPasswordHasherInterface $passwordHasher, EntityManagerInterface $entityManager, ?string $token = null): Response
    {
        if ($token) {
            $user = $entityManager->getRepository(User::class)->findOneBy(['resetToken' => $token]);

            if (null === $user) {
                $this->addFlash('reset_password_error', 'Token de réinitialisation invalide.');
                return $this->redirectToRoute('app_forgotten_password');
            }

            // Vérifier si le token a expiré
            if ($user->getResetTokenExpiresAt() && $user->getResetTokenExpiresAt() < new \DateTime()) {
                $this->addFlash('reset_password_error', 'Le token de réinitialisation a expiré.');
                return $this->redirectToRoute('app_forgotten_password');
            }

            // Stocker le token en session pour la validation finale
            $request->getSession()->set('reset_password_token', $token);
            
            return $this->redirectToRoute('app_reset_password_process');
        }

        return $this->redirectToRoute('app_forgotten_password');
    }

    #[Route('/reset-password/process', name: 'app_reset_password_process')]
    public function processReset(Request $request, UserPasswordHasherInterface $passwordHasher, EntityManagerInterface $entityManager): Response
    {
        $token = $request->getSession()->get('reset_password_token');
        
        if (!$token) {
            return $this->redirectToRoute('app_forgotten_password');
        }

        $user = $entityManager->getRepository(User::class)->findOneBy(['resetToken' => $token]);
        
        if (!$user) {
            $this->addFlash('reset_password_error', 'Utilisateur non trouvé.');
            return $this->redirectToRoute('app_forgotten_password');
        }

        $form = $this->createForm(ResetPasswordFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Effacer le token
            $user->setResetToken(null);
            $user->setResetTokenExpiresAt(null);
            
            // Encoder le nouveau mot de passe
            $user->setPassword($passwordHasher->hashPassword($user, $form->get('plainPassword')->getData()));
            
            $entityManager->flush();
            
            // Effacer le token de session
            $request->getSession()->remove('reset_password_token');

            $this->addFlash('success', 'Votre mot de passe a été réinitialisé avec succès. Vous pouvez maintenant vous connecter.');
            
            return $this->redirectToRoute('app_login');
        }

        return $this->render('reset_password/reset.html.twig', [
            'resetForm' => $form->createView(),
        ]);
    }

    /**
     * Génère et persiste un token de réinitialisation.
     */
    private function setResetToken(User $user, EntityManagerInterface $entityManager): void
    {
        // Générer un token aléatoire sécurisé
        $token = bin2hex(random_bytes(32));
        
        $user->setResetToken($token);
        $user->setResetTokenExpiresAt(new \DateTime('+1 hour')); // Valide 1 heure
        
        $entityManager->flush();
    }

    /**
     * Envoie l'email de réinitialisation.
     */
    private function sendResetEmail(MailerInterface $mailer, User $user): void
    {
        $resetUrl = $this->generateUrl(
            'app_reset_password',
            ['token' => $user->getResetToken()],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        $email = (new TemplatedEmail())
            ->from(new Address('noreply@librairie.com', 'Librairie'))
            ->to($user->getEmail())
            ->subject('Réinitialisation de votre mot de passe')
            ->htmlTemplate('reset_password/email.html.twig')
            ->context([
                'resetUrl' => $resetUrl,
                'user' => $user,
            ]);

        $mailer->send($email);
    }
}

