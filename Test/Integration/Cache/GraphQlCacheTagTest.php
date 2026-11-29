<?php declare(strict_types=1);

namespace Yireo\Webp2GraphQl\Test\Integration\Cache;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Registry;
use Magento\GraphQl\Controller\GraphQl as GraphQlController;
use Magento\PageCache\Model\Cache\Type as PageCache;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;
use Yireo\Webp2GraphQl\Resolver\WebpUrlIdentity;

/**
 * @magentoAppArea graphql
 * @magentoCache full_page enabled
 * @magentoDbIsolation disabled
 * @magentoAppIsolation enabled
 */
class GraphQlCacheTagTest extends TestCase
{
    private ObjectManagerInterface $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->objectManager->get(Registry::class)->register('use_page_cache_plugin', true, true);
    }

    protected function tearDown(): void
    {
        $this->objectManager->get(Registry::class)->unregister('use_page_cache_plugin');
        $this->objectManager->get(PageCache::class)->clean();
    }

    /**
     * @magentoDataFixture Magento/Catalog/_files/product_simple_with_media_gallery_entries.php
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 1
     */
    public function testResponseWithUrlWebpHasWebpCacheTag(): void
    {
        $this->assertContains(WebpUrlIdentity::CACHE_TAG, $this->getCacheTags(
            '{ products(search: "Simple Product", pageSize: 1) { items { sku media_gallery { url url_webp } } } }'
        ));
    }

    /**
     * @magentoDataFixture Magento/Catalog/_files/product_simple_with_media_gallery_entries.php
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 1
     */
    public function testResponseWithUrlWebpOfProductImageHasWebpCacheTag(): void
    {
        $this->assertContains(WebpUrlIdentity::CACHE_TAG, $this->getCacheTags(
            '{ products(search: "Simple Product", pageSize: 1) { items { sku small_image { url url_webp } } } }'
        ));
    }

    /**
     * @magentoDataFixture Magento/Catalog/_files/product_simple_with_media_gallery_entries.php
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 0
     */
    public function testResponseWithUrlWebpHasWebpCacheTagWhenWebp2IsDisabled(): void
    {
        $this->assertContains(WebpUrlIdentity::CACHE_TAG, $this->getCacheTags(
            '{ products(search: "Simple Product", pageSize: 1) { items { sku media_gallery { url url_webp } } } }'
        ));
    }

    /**
     * @magentoDataFixture Magento/Catalog/_files/product_simple_with_media_gallery_entries.php
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 1
     */
    public function testResponseWithoutUrlWebpHasNoWebpCacheTag(): void
    {
        $cacheTags = $this->getCacheTags(
            '{ products(search: "Simple Product", pageSize: 1) { items { sku media_gallery { url } } } }'
        );

        $this->assertContains('cat_p', $cacheTags);
        $this->assertNotContains(WebpUrlIdentity::CACHE_TAG, $cacheTags);
    }

    /**
     * @param string $query
     * @return string[]
     */
    private function getCacheTags(string $query): array
    {
        $queryParams = ['query' => $query];
        $request = $this->objectManager->get(HttpRequest::class);
        $request->setPathInfo('/graphql');
        $request->setMethod('GET');
        $request->setParams($queryParams);
        $request->setUri('/graphql?'.http_build_query($queryParams));

        /** @var HttpResponse $response */
        $response = $this->objectManager->create(GraphQlController::class)->dispatch($request);
        $this->assertSame(200, $response->getHttpResponseCode(), (string)$response->getContent());
        $this->assertStringNotContainsString('"errors"', (string)$response->getContent());

        $header = $response->getHeader('X-Magento-Tags');
        $this->assertNotFalse($header, 'No X-Magento-Tags header in response');

        return explode(',', $header->getFieldValue());
    }
}
