<?php

namespace App\Controller;

use App\Repository\ProduitRepository;
use App\Repository\VenteRepository;
use App\Repository\VenteProduitRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin', name: 'app_admin_')]
class AdminController extends AbstractController
{
    #[Route('/dashboard', name: 'dashboard', methods: ['GET'])]
    public function index(
        ProduitRepository $produitRepository,
        VenteRepository $venteRepository,
        VenteProduitRepository $venteProduitRepository
    ): Response {
        // Statistiques
        $totalProduits = $produitRepository->count([]);
        $totalVentes = $venteRepository->count([]);
        
        // Calcul du chiffre d'affaires total
        $ventes = $venteRepository->findAll();
        $chiffreAffaires = 0;
        foreach ($ventes as $vente) {
            foreach ($vente->getVenteProduits() as $vp) {
                $prix = floatval($vp->getProduit()->getPrix());
                $quantite = $vp->getQuantite();
                $chiffreAffaires += $prix * $quantite;
            }
        }

        // Dernières ventes
        $dernieresVentes = $venteRepository->findBy([], ['date' => 'DESC'], 5);

        // Produits ajoutés par les utilisateurs (avec owner - ceux des users)
        $produitsUsers = $produitRepository->findBy(['owner' => null], ['id' => 'DESC']);

        return $this->render('admin/dashboard.html.twig', [
            'totalProduits' => $totalProduits,
            'totalVentes' => $totalVentes,
            'chiffreAffaires' => $chiffreAffaires,
            'dernieresVentes' => $dernieresVentes,
            'produitsUsers' => $produitsUsers,
        ]);
    }
}

