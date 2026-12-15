<?php

namespace App\Controller\Api;

use App\Entity\User;
use App\Enum\UserRole;
use App\Service\Product\ProductService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ProductController extends AbstractController
{
    public function __construct(
        private readonly ProductService $productService,
    )
    {
    }

    #[Route('/api/products/popular', name: 'api_products_popular', methods: ['GET'])]
    public function popular(Request $request, #[CurrentUser] ?User $user = null): JsonResponse
    {
        $limit = max(1, min((int)$request->query->get('limit', 12), 12));
        $regionIsoCode = $this->resolveRegionIsoCodeFromBuyer($user);

        return $this->json([
            'products' => $this->productService->listPopularProducts($limit, $regionIsoCode),
        ]);
    }

    #[Route('/api/products/{id}', name: 'api_products_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function product(int $id): JsonResponse
    {
        return $this->json($this->productService->getProductById($id));
    }

    private function resolveRegionIsoCodeFromBuyer(?User $user): ?string
    {
        if ($user === null || $user->getRole() !== UserRole::Buyer) {
            return null;
        }
        $regionIsoCode = $user->getRegionIsoCode();
        return ($regionIsoCode) ?: null;
    }
}
