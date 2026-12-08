<?php declare(strict_types=1);

namespace Yireo\Webp2GraphQl\Test\Integration\Plugin;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\PageCache\Model\Cache\Type as PageCache;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;
use Yireo\NextGenImages\Exception\ConvertorException;
use Yireo\NextGenImages\Image\Image;
use Yireo\Webp2\Convertor\Convertor;
use Yireo\Webp2\Convertor\ConvertWrapper;
use Yireo\Webp2GraphQl\Resolver\WebpUrlIdentity;

/**
 * @magentoCache full_page enabled
 * @magentoAppIsolation enabled
 */
class CleanGraphQlCacheAfterConversionTest extends TestCase
{
    private const WEBP_RESPONSE = 'webp2graphql_webp_response';
    private const OTHER_RESPONSE = 'webp2graphql_other_response';

    private ObjectManagerInterface $objectManager;
    private string $folder;
    private int $conversions = 0;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->folder = $this->objectManager->get(DirectoryList::class)->getPath(DirectoryList::MEDIA)
            .'/webp2graphql-test-'.uniqid();
        $this->objectManager->get(FileDriver::class)->createDirectory($this->folder);

        $pageCache = $this->objectManager->get(PageCache::class);
        $pageCache->save('webp', self::WEBP_RESPONSE, [WebpUrlIdentity::CACHE_TAG]);
        $pageCache->save('other', self::OTHER_RESPONSE, ['cat_p']);
    }

    protected function tearDown(): void
    {
        $fileDriver = $this->objectManager->get(FileDriver::class);
        if ($fileDriver->isExists($this->folder)) {
            $fileDriver->deleteDirectory($this->folder);
        }

        $this->objectManager->get(PageCache::class)->clean();
    }

    /**
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/convert_images 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/target_directory same_as_source
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/hash 0
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 1
     */
    public function testCleansWebpCacheTagWhenNewWebpIsCreated(): void
    {
        $this->createJpeg($this->folder.'/image.jpg', time() - 60);

        $webpImage = $this->convert($this->folder.'/image.jpg');

        $this->assertSame($this->folder.'/image.jpg.webp', $webpImage->getPath());
        $this->assertSame(1, $this->conversions);
        $this->assertFalse($this->isCached(self::WEBP_RESPONSE), 'Response with url_webp is still cached');
        $this->assertTrue($this->isCached(self::OTHER_RESPONSE), 'Other responses should stay cached');
    }

    /**
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/convert_images 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/target_directory same_as_source
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/hash 0
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 1
     */
    public function testCleansWebpCacheTagWhenStaleWebpIsRecreated(): void
    {
        $this->createJpeg($this->folder.'/image.jpg', time() - 60);
        $this->createFile($this->folder.'/image.jpg.webp', time() - 3600);

        $this->convert($this->folder.'/image.jpg');

        $this->assertSame(1, $this->conversions);
        $this->assertFalse($this->isCached(self::WEBP_RESPONSE), 'Response with url_webp is still cached');
    }

    /**
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/convert_images 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/target_directory same_as_source
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/hash 0
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 1
     */
    public function testKeepsCacheWhenWebpIsAlreadyUpToDate(): void
    {
        $this->createJpeg($this->folder.'/image.jpg', time() - 60);
        $this->createFile($this->folder.'/image.jpg.webp', time());

        $this->convert($this->folder.'/image.jpg');

        $this->assertSame(0, $this->conversions);
        $this->assertTrue($this->isCached(self::WEBP_RESPONSE), 'Response with url_webp should stay cached');
    }

    /**
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/convert_images 1
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 0
     */
    public function testKeepsCacheWhenConversionFails(): void
    {
        $this->createJpeg($this->folder.'/image.jpg', time() - 60);

        try {
            $this->convert($this->folder.'/image.jpg');
            $this->fail('Expected a ConvertorException');
        } catch (ConvertorException $exception) {
            $this->assertSame('WebP conversion is not enabled', $exception->getMessage());
        }

        $this->assertTrue($this->isCached(self::WEBP_RESPONSE), 'Response with url_webp should stay cached');
    }

    private function convert(string $sourcePath): Image
    {
        $convertWrapper = $this->createMock(ConvertWrapper::class);
        $convertWrapper->method('convert')->willReturnCallback(
            function (string $source, string $destination): void {
                $this->conversions++;
                $this->createFile($destination, time());
            }
        );

        $image = $this->objectManager->create(Image::class, [
            'path' => $sourcePath,
            'url' => 'http://localhost/media/'.basename($this->folder).'/'.basename($sourcePath),
        ]);
        $convertor = $this->objectManager->create(Convertor::class, ['convertWrapper' => $convertWrapper]);

        return $convertor->convertImage($image);
    }

    private function isCached(string $identifier): bool
    {
        return $this->objectManager->get(PageCache::class)->load($identifier) !== false;
    }

    private function createJpeg(string $path, int $modificationTime): void
    {
        $fixture = $this->objectManager->get(DirectoryList::class)->getRoot()
            .'/dev/tests/integration/testsuite/Magento/Catalog/_files/magento_image.jpg';
        $fileDriver = $this->objectManager->get(FileDriver::class);
        $fileDriver->copy($fixture, $path);
        $fileDriver->touch($path, $modificationTime);
    }

    private function createFile(string $path, int $modificationTime): void
    {
        $fileDriver = $this->objectManager->get(FileDriver::class);
        $fileDriver->filePutContents($path, 'image');
        $fileDriver->touch($path, $modificationTime);
    }
}
