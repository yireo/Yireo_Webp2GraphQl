<?php declare(strict_types=1);

namespace Yireo\Webp2GraphQl\Plugin;

use LogicException;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\LocalizedException;
use Yireo\NextGenImages\Image\Image;
use Yireo\NextGenImages\Image\TargetImageFactory;
use Yireo\NextGenImages\Util\File;
use Yireo\Webp2\Convertor\Convertor;
use Yireo\Webp2GraphQl\Resolver\WebpUrlIdentity;

class CleanGraphQlCacheAfterConversion
{
    /**
     * @param TargetImageFactory $targetImageFactory
     * @param File $file
     * @param EventManager $eventManager
     * @param WebpUrlIdentity $webpUrlIdentity
     */
    public function __construct(
        private readonly TargetImageFactory $targetImageFactory,
        private readonly File $file,
        private readonly EventManager $eventManager,
        private readonly WebpUrlIdentity $webpUrlIdentity
    ) {
    }

    /**
     * Clean cached GraphQL responses with `url_webp` once a new or updated WebP image has been created
     *
     * @param Convertor $subject
     * @param callable $proceed
     * @param Image $image
     * @return Image
     */
    public function aroundConvertImage(Convertor $subject, callable $proceed, Image $image): Image
    {
        $wasUpToDate = $this->isUpToDate($image);
        $webpImage = $proceed($image);

        if (!$wasUpToDate && $this->file->fileExists($webpImage->getPath())) {
            $this->eventManager->dispatch('clean_cache_by_tags', ['object' => $this->webpUrlIdentity]);
        }

        return $webpImage;
    }

    /**
     * Check whether the WebP image of the given image already exists and is newer than the image itself
     *
     * @param Image $image
     * @return bool
     */
    private function isUpToDate(Image $image): bool
    {
        try {
            $webpPath = $this->targetImageFactory->create($image, 'webp')->getPath();
        } catch (LocalizedException|LogicException $exception) {
            return false;
        }

        return $this->file->fileExists($webpPath) && !$this->file->needsConversion($image->getPath(), $webpPath);
    }
}
