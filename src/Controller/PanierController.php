<?php

namespace App\Controller;

use App\Entity\Produit;
use App\Service\PanierService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/panier')]
final class PanierController extends AbstractController
{
    #[Route('', name: 'app_panier', methods: ['GET'])]
    public function index(PanierService $panierService): Response
    {
        $details = $panierService->getDetails();

        return $this->render('panier/index.html.twig', [
            'items' => $details['items'],
            'total' => $details['total'],
            'totalQuantite' => $details['totalQuantite'],
            'panierSession' => $panierService->getPanier(),
        ]);
    }

    #[Route('/ajouter/{id}', name: 'app_panier_ajouter', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function ajouter(
        Produit $produit,
        Request $request,
        PanierService $panierService,
    ): Response {
        if (!$this->isCsrfTokenValid('panier_ajouter_' . $produit->getId(), $request->request->getString('_token'))) {
            $this->addFlash('warning', 'Jeton de sécurité invalide. Veuillez réessayer.');

            return $this->redirectToRoute('app_produit_show', ['id' => $produit->getId()]);
        }

        $quantite = max(1, $request->request->getInt('quantite', 1));
        $resultat = $panierService->ajouter($produit, $quantite);

        if ($resultat['ajoutee'] === 0) {
            if (($produit->getQuantite() ?? 0) <= 0) {
                $this->addFlash('warning', sprintf('« %s » est actuellement en rupture de stock.', $produit->getNom()));
            } else {
                $this->addFlash('warning', sprintf('Le stock maximum disponible pour « %s » (%d u.) est déjà dans votre panier.', $produit->getNom(), $produit->getQuantite()));
            }
        } elseif ($resultat['plafondAtteint']) {
            $this->addFlash('warning', sprintf('Quantité ajustée au stock disponible : %d unité(s) de « %s » dans votre panier.', $resultat['quantiteTotale'], $produit->getNom()));
        } else {
            $this->addFlash('success', sprintf('%d unité(s) de « %s » ajoutée(s) à votre panier.', $resultat['ajoutee'], $produit->getNom()));
        }

        if ($request->request->getString('redirect') === 'show') {
            return $this->redirectToRoute('app_produit_show', ['id' => $produit->getId()]);
        }

        return $this->redirectToRoute('app_panier');
    }

    #[Route('/modifier/{id}', name: 'app_panier_modifier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function modifier(
        Produit $produit,
        Request $request,
        PanierService $panierService,
    ): Response {
        if (!$this->isCsrfTokenValid('panier_modifier_' . $produit->getId(), $request->request->getString('_token'))) {
            $this->addFlash('warning', 'Jeton de sécurité invalide. Veuillez réessayer.');

            return $this->redirectToRoute('app_panier');
        }

        $quantite = $request->request->getInt('quantite', 1);
        $resultat = $panierService->modifierQuantite($produit, $quantite);

        if ($resultat['quantite'] === 0) {
            $this->addFlash('success', sprintf('« %s » a été retiré de votre panier.', $produit->getNom()));
        } elseif ($resultat['plafondAtteint']) {
            $this->addFlash('warning', sprintf('Stock limité : quantité de « %s » ajustée à %d unité(s).', $produit->getNom(), $resultat['quantite']));
        } else {
            $this->addFlash('success', sprintf('Quantité de « %s » mise à jour (%d).', $produit->getNom(), $resultat['quantite']));
        }

        return $this->redirectToRoute('app_panier');
    }

    #[Route('/diminuer/{id}', name: 'app_panier_diminuer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function diminuer(
        Produit $produit,
        Request $request,
        PanierService $panierService,
    ): Response {
        if (!$this->isCsrfTokenValid('panier_diminuer_' . $produit->getId(), $request->request->getString('_token'))) {
            $this->addFlash('warning', 'Jeton de sécurité invalide. Veuillez réessayer.');

            return $this->redirectToRoute('app_panier');
        }

        if ($produit->getId() !== null) {
            $panierService->diminuer($produit->getId());
        }

        return $this->redirectToRoute('app_panier');
    }

    #[Route('/supprimer/{id}', name: 'app_panier_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function supprimer(
        Produit $produit,
        Request $request,
        PanierService $panierService,
    ): Response {
        if (!$this->isCsrfTokenValid('panier_supprimer_' . $produit->getId(), $request->request->getString('_token'))) {
            $this->addFlash('warning', 'Jeton de sécurité invalide. Veuillez réessayer.');

            return $this->redirectToRoute('app_panier');
        }

        if ($produit->getId() !== null) {
            $panierService->supprimer($produit->getId());
            $this->addFlash('success', sprintf('« %s » a été supprimé du panier.', $produit->getNom()));
        }

        return $this->redirectToRoute('app_panier');
    }

    #[Route('/vider', name: 'app_panier_vider', methods: ['POST'])]
    public function vider(
        Request $request,
        PanierService $panierService,
    ): Response {
        if (!$this->isCsrfTokenValid('panier_vider', $request->request->getString('_token'))) {
            $this->addFlash('warning', 'Jeton de sécurité invalide. Veuillez réessayer.');

            return $this->redirectToRoute('app_panier');
        }

        $panierService->vider();
        $this->addFlash('success', 'Votre panier a été vidé.');

        return $this->redirectToRoute('app_panier');
    }
}
