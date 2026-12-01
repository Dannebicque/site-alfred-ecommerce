<?php

namespace App\Service;

use App\Entity\Produit;
use App\Repository\ProduitRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

class PanierService
{
    private const SESSION_KEY = 'panier';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProduitRepository $produitRepository,
    ) {
    }

    /**
     * Retourne le panier brut stocké en session : [id => quantite].
     *
     * @return array<int, int>
     */
    public function getPanier(): array
    {
        $session = $this->getSession();
        if ($session === null) {
            return [];
        }

        $panier = $session->get(self::SESSION_KEY, []);

        return is_array($panier) ? $panier : [];
    }

    /**
     * Ajoute une quantité donnée d'un produit au panier en session (plafonnée au stock disponible).
     *
     * @return array{ajoutee: int, quantiteTotale: int, plafondAtteint: bool}
     */
    public function ajouter(Produit $produit, int $quantite = 1): array
    {
        $id = $produit->getId();
        $stockDisponible = max(0, (int) $produit->getQuantite());

        if ($id === null || $stockDisponible === 0 || $quantite <= 0) {
            return [
                'ajoutee' => 0,
                'quantiteTotale' => $id !== null ? $this->getQuantiteProduit($id) : 0,
                'plafondAtteint' => $stockDisponible === 0,
            ];
        }

        $panier = $this->getPanier();
        $quantiteActuelle = $panier[$id] ?? 0;
        $nouvelleQuantite = min($stockDisponible, $quantiteActuelle + $quantite);
        $quantiteAjoutee = $nouvelleQuantite - $quantiteActuelle;

        if ($nouvelleQuantite > 0) {
            $panier[$id] = $nouvelleQuantite;
            $this->savePanier($panier);
        }

        return [
            'ajoutee' => $quantiteAjoutee,
            'quantiteTotale' => $nouvelleQuantite,
            'plafondAtteint' => ($quantiteActuelle + $quantite) > $stockDisponible,
        ];
    }

    /**
     * Définit la quantité exacte d'un produit dans le panier (supprime si <= 0, plafonne au stock).
     *
     * @return array{quantite: int, plafondAtteint: bool}
     */
    public function modifierQuantite(Produit $produit, int $quantite): array
    {
        $id = $produit->getId();
        if ($id === null) {
            return ['quantite' => 0, 'plafondAtteint' => false];
        }

        if ($quantite <= 0) {
            $this->supprimer($id);

            return ['quantite' => 0, 'plafondAtteint' => false];
        }

        $stockDisponible = max(0, (int) $produit->getQuantite());
        if ($stockDisponible === 0) {
            $this->supprimer($id);

            return ['quantite' => 0, 'plafondAtteint' => true];
        }

        $nouvelleQuantite = min($stockDisponible, $quantite);
        $panier = $this->getPanier();
        $panier[$id] = $nouvelleQuantite;
        $this->savePanier($panier);

        return [
            'quantite' => $nouvelleQuantite,
            'plafondAtteint' => $quantite > $stockDisponible,
        ];
    }

    public function diminuer(int $id): void
    {
        $panier = $this->getPanier();
        if (!isset($panier[$id])) {
            return;
        }

        if ($panier[$id] > 1) {
            $panier[$id]--;
            $this->savePanier($panier);
        } else {
            $this->supprimer($id);
        }
    }

    public function supprimer(int $id): void
    {
        $panier = $this->getPanier();
        if (isset($panier[$id])) {
            unset($panier[$id]);
            $this->savePanier($panier);
        }
    }

    public function vider(): void
    {
        $session = $this->getSession();
        $session?->remove(self::SESSION_KEY);
    }

    public function getQuantiteProduit(int $id): int
    {
        $panier = $this->getPanier();

        return $panier[$id] ?? 0;
    }

    public function getNombreArticles(): int
    {
        return array_sum($this->getPanier());
    }

    /**
     * Hydrate le panier de la session avec les entités Produit depuis la base de données.
     *
     * @return array{
     *     items: array<int, array{produit: Produit, quantite: int, prixUnitaire: float, sousTotal: float}>,
     *     total: float,
     *     totalQuantite: int
     * }
     */
    public function getDetails(): array
    {
        $panier = $this->getPanier();
        if ($panier === []) {
            return [
                'items' => [],
                'total' => 0.0,
                'totalQuantite' => 0,
            ];
        }

        $produits = $this->produitRepository->findBy(['id' => array_keys($panier)]);
        $produitsParId = [];
        foreach ($produits as $produit) {
            if ($produit->getId() !== null) {
                $produitsParId[$produit->getId()] = $produit;
            }
        }

        $items = [];
        $total = 0.0;
        $totalQuantite = 0;
        $panierNettoye = [];

        foreach ($panier as $id => $quantite) {
            if (!isset($produitsParId[$id])) {
                continue;
            }

            $produit = $produitsParId[$id];
            $stockDisponible = max(0, (int) $produit->getQuantite());
            if ($stockDisponible === 0 || $quantite <= 0) {
                continue;
            }

            $quantiteEffective = min((int) $quantite, $stockDisponible);
            $prixUnitaire = (float) $produit->getPrix();
            $sousTotal = $prixUnitaire * $quantiteEffective;

            $panierNettoye[$id] = $quantiteEffective;
            $items[] = [
                'produit' => $produit,
                'quantite' => $quantiteEffective,
                'prixUnitaire' => $prixUnitaire,
                'sousTotal' => $sousTotal,
            ];

            $total += $sousTotal;
            $totalQuantite += $quantiteEffective;
        }

        if ($panierNettoye !== $panier) {
            $this->savePanier($panierNettoye);
        }

        return [
            'items' => $items,
            'total' => $total,
            'totalQuantite' => $totalQuantite,
        ];
    }

    /**
     * @param array<int, int> $panier
     */
    private function savePanier(array $panier): void
    {
        $session = $this->getSession();
        if ($session === null) {
            return;
        }

        if ($panier === []) {
            $session->remove(self::SESSION_KEY);
        } else {
            $session->set(self::SESSION_KEY, $panier);
        }
    }

    private function getSession(): ?SessionInterface
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return null;
        }

        return $request->getSession();
    }
}
