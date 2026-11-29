<?php declare(strict_types=1);

namespace Yireo\Webp2GraphQl\Test\Integration\Cache;

use Magento\GraphQlCache\Controller\AbstractGraphqlCacheTest;
use Yireo\Webp2GraphQl\Resolver\WebpUrlIdentity;

/**
 * @magentoAppArea graphql
 * @magentoCache full_page enabled
 * @magentoDbIsolation disabled
 */
class GraphQlCacheTagTest extends AbstractGraphqlCacheTest
{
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
        $response = $this->dispatchGraphQlGETRequest(['query' => $query]);
        $this->assertSame(200, $response->getHttpResponseCode(), (string)$response->getContent());
        $this->assertStringNotContainsString('"errors"', (string)$response->getContent());

        $header = $response->getHeader('X-Magento-Tags');
        $this->assertNotFalse($header, 'No X-Magento-Tags header in response');

        return explode(',', $header->getFieldValue());
    }
}
