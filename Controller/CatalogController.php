<?php

namespace App\Controller\Api;

use App\Service\Catalog\CatalogService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class CatalogController extends AbstractController
{
    public function __construct(
        private readonly CatalogService $catalogService,
    )
    {
    }

    #[Route('/api/categories', name: 'api_categories', methods: ['GET'])]
    public function categories(): JsonResponse
    {
        return $this->json([
            'groups' => $this->catalogService->listCategoryGroups(),
        ]);
    }

    #[Route('/api/categories/{slug}', name: 'api_categories_show', methods: ['GET'], requirements: ['slug' => '[a-z0-9\-]+'])]
    public function category(string $slug, Request $request): JsonResponse
    {
        $limit = max(1, min((int)$request->query->get('limit', 48), 48));
        $page = max((int)$request->query->get('page', 1), 1);
        $regionIsoCode = $this->resolveRegionIsoCodeFromRequest($request);
        $payload = $this->catalogService->getCategoryBySlug($slug, $limit, $page, $regionIsoCode);

        return $this->json($payload);
    }

    private function resolveRegionIsoCodeFromRequest(Request $request): ?string
    {
        $value = trim((string)$request->query->get('region', ''));
        return ($value) ?: null;
    }
}
