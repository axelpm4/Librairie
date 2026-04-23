<?php

namespace App\Controller;

use App\Entity\Produit;
use App\Entity\Vente;
use App\Entity\VenteProduit;
use App\Form\ProduitType;
use App\Repository\ProduitRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/produit')]
final class ProduitController extends AbstractController
{
    #[Route(name: 'app_produit_index', methods: ['GET'])]
    public function index(ProduitRepository $produitRepository): Response
    {
        return $this->render('produit/index.html.twig', [
            'produits' => $produitRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_produit_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, SluggerInterface $slugger): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        
        $user = $this->getUser();
        if (!$user instanceof \App\Entity\User) {
            return $this->redirectToRoute('app_login');
        }
        
        $produit = new Produit();
        $produit->setOwner($user);
        
        $form = $this->createForm(ProduitType::class, $produit);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Gestion de l'upload de l'image
            $imageFile = $form->get('image')->getData();
            if ($imageFile instanceof UploadedFile) {
                $originalFilename = pathinfo($imageFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeFilename = $slugger->slug($originalFilename);
                $newFilename = $safeFilename.'-'.uniqid().'.'.$imageFile->guessExtension();
                
                // Déplacer le fichier dans le répertoire public/images
                $imageFile->move(
                    $this->getParameter('images_directory'),
                    $newFilename
                );
                
                // Sauvegarder le nom du fichier dans l'entité
                $produit->setImage($newFilename);
            }

            $entityManager->persist($produit);
            $entityManager->flush();

            return $this->redirectToRoute('app_produit_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('produit/new.html.twig', [
            'produit' => $produit,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_produit_show', methods: ['GET'])]
    public function show(Produit $produit): Response
    {
        return $this->render('produit/show.html.twig', [
            'produit' => $produit,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_produit_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Produit $produit, EntityManagerInterface $entityManager): Response
    {
        // Vérifier que l'utilisateur est owner OU admin
        $user = $this->getUser();
        $isAdmin = $this->isGranted('ROLE_ADMIN');
        
        if (!$produit->isOwner($user) && !$isAdmin) {
            $this->addFlash('error', 'Vous ne pouvez pas modifier ce produit.');
            return $this->redirectToRoute('app_produit_index');
        }

        $form = $this->createForm(ProduitType::class, $produit);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_produit_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('produit/edit.html.twig', [
            'produit' => $produit,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_produit_delete', methods: ['POST'])]
    public function delete(Request $request, Produit $produit, EntityManagerInterface $entityManager): Response
    {
        // Vérifier que l'utilisateur est owner OU admin
        $user = $this->getUser();
        $isAdmin = $this->isGranted('ROLE_ADMIN');
        
        if (!$produit->isOwner($user) && !$isAdmin) {
            $this->addFlash('error', 'Vous ne pouvez pas supprimer ce produit.');
            return $this->redirectToRoute('app_produit_index');
        }

        if ($this->isCsrfTokenValid('delete'.$produit->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($produit);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_produit_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/acheter', name: 'app_produit_acheter', methods: ['GET', 'POST'])]
    public function acheter(Produit $produit, Request $request, EntityManagerInterface $entityManager, MailerInterface $mailer): Response
    {
        // Vérifier que l'utilisateur est connecté
        $user = $this->getUser();
        
        // Debug: voir ce qui se passe
        if (!$user instanceof \App\Entity\User) {
            $this->addFlash('error', 'Vous devez être connecté pour acheter. User: ' . gettype($user));
            return $this->redirectToRoute('app_login');
        }

        if ($request->isMethod('POST')) {
            // Créer la vente
            $vente = new Vente();
            $vente->setDate(new \DateTime());
            $vente->setLibelle('Achat de ' . $produit->getTitre());
            $vente->setUser($user);

            // Ajouter le produit vendu
            $venteProduit = new VenteProduit();
            $venteProduit->setProduit($produit);
            $venteProduit->setVente($vente);
            $venteProduit->setQuantite(1);

            $entityManager->persist($vente);
            $entityManager->persist($venteProduit);
            $entityManager->flush();

            // Envoyer l'email de confirmation
            $email = (new Email())
                ->from('noreply@librairie.com')
                ->to($user->getEmail())
                ->subject('Confirmation de votre commande - Librairie')
                ->html($this->renderView('emails/confirmation_vente.html.twig', [
                    'vente' => $vente
                ]));

            $mailer->send($email);

            $this->addFlash('success', 'Achat effectué ! Un email de confirmation a été envoyé.');
            return $this->redirectToRoute('app_produit_index');
        }

        return $this->render('produit/acheter.html.twig', [
            'produit' => $produit,
        ]);
    }
}
