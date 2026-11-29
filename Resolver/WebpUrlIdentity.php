<?php declare(strict_types=1);

namespace Yireo\Webp2GraphQl\Resolver;

use Magento\Framework\DataObject\IdentityInterface as CacheIdentityInterface;
use Magento\Framework\GraphQl\Query\Resolver\IdentityInterface;

/**
 * Cache tag of every GraphQL response containing `url_webp`, which is cleaned once a new WebP image is created
 */
class WebpUrlIdentity implements IdentityInterface, CacheIdentityInterface
{
    public const CACHE_TAG = 'yireo_webp2_graphql';

    /**
     * Return the cache tag of GraphQL responses containing `url_webp`
     *
     * @param array $resolvedData
     * @return string[]
     */
    public function getIdentities(array $resolvedData = []): array
    {
        return [self::CACHE_TAG];
    }
}
