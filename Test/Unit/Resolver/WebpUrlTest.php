<?php declare(strict_types=1);

namespace Yireo\Webp2GraphQl\Test\Unit\Resolver;

use LogicException;
use Magento\CatalogGraphQl\Model\Resolver\Product\MediaGallery\Url as UrlResolver;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NotFoundException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Framework\Phrase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Throwable;
use Yireo\NextGenImages\Config\Config as NextGenImagesConfig;
use Yireo\NextGenImages\Exception\ConvertorException;
use Yireo\NextGenImages\Image\Image;
use Yireo\NextGenImages\Image\ImageFactory;
use Yireo\NextGenImages\Image\TargetImageFactory;
use Yireo\NextGenImages\Logger\Debugger;
use Yireo\NextGenImages\Util\File;
use Yireo\NextGenImages\Util\UrlConvertor;
use Yireo\Webp2\Config\Config as Webp2Config;
use Yireo\Webp2GraphQl\Resolver\WebpUrl;

class WebpUrlTest extends TestCase
{
    private const SOURCE_URL = 'http://localhost/media/catalog/product/test.jpg';
    private const WEBP_URL = 'http://localhost/media/catalog/product/test.webp';

    private string $root;
    private UrlResolver&MockObject $urlResolver;
    private NextGenImagesConfig&MockObject $nextGenImagesConfig;
    private Webp2Config&MockObject $webp2Config;
    private ImageFactory&MockObject $imageFactory;
    private TargetImageFactory&MockObject $targetImageFactory;
    private DirectoryList&MockObject $directoryList;
    private FileDriver $fileDriver;
    private array $links = [];

    protected function setUp(): void
    {
        $this->fileDriver = new FileDriver();
        $this->root = sys_get_temp_dir().'/webp2graphql-unit-'.uniqid();
        $this->fileDriver->createDirectory($this->root.'/pub/media/catalog/product');
        $this->fileDriver->createDirectory($this->root.'/pub/static/frontend');
        $this->fileDriver->createDirectory($this->root.'/var');

        $this->urlResolver = $this->createMock(UrlResolver::class);
        $this->urlResolver->method('resolve')->willReturn(self::SOURCE_URL);

        $this->nextGenImagesConfig = $this->createMock(NextGenImagesConfig::class);
        $this->nextGenImagesConfig->method('enabled')->willReturn(true);
        $this->webp2Config = $this->createMock(Webp2Config::class);
        $this->webp2Config->method('enabled')->willReturn(true);

        $this->imageFactory = $this->createMock(ImageFactory::class);
        $this->targetImageFactory = $this->createMock(TargetImageFactory::class);

        $this->directoryList = $this->createMock(DirectoryList::class);
        $this->directoryList->method('getRoot')->willReturn($this->root);
        $this->directoryList->method('getPath')->willReturnMap([
            [DirectoryList::MEDIA, $this->root.'/pub/media'],
            [DirectoryList::STATIC_VIEW, $this->root.'/pub/static'],
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->links as $link) {
            $this->fileDriver->deleteFile($link);
        }

        if ($this->fileDriver->isExists($this->root)) {
            $this->fileDriver->deleteDirectory($this->root);
        }
    }

    public function testReturnsWebpUrlWhenUpToDateWebpExists(): void
    {
        $this->setImages('pub/media/catalog/product/test.jpg', 'pub/media/catalog/product/test.webp');
        $this->createFile('pub/media/catalog/product/test.jpg', time() - 60);
        $this->createFile('pub/media/catalog/product/test.webp');

        $this->assertSame(self::WEBP_URL, $this->resolve());
    }

    public function testReturnsWebpUrlForImageInPubStatic(): void
    {
        $this->setImages('pub/static/frontend/placeholder.png', 'pub/static/frontend/placeholder.webp');
        $this->createFile('pub/static/frontend/placeholder.png', time() - 60);
        $this->createFile('pub/static/frontend/placeholder.webp');

        $this->assertSame(self::WEBP_URL, $this->resolve());
    }

    #[DataProvider('getUpperCaseSourcePaths')]
    public function testAcceptsUpperCaseExtensions(string $sourcePath): void
    {
        $this->setImages($sourcePath, 'pub/media/catalog/product/test.webp');
        $this->createFile($sourcePath, time() - 60);
        $this->createFile('pub/media/catalog/product/test.webp');

        $this->assertSame(self::WEBP_URL, $this->resolve());
    }

    /**
     * @return array<int, array<int, string>>
     */
    public static function getUpperCaseSourcePaths(): array
    {
        return [
            ['pub/media/catalog/product/test.JPG'],
            ['pub/media/catalog/product/test.Jpeg'],
            ['pub/media/catalog/product/test.PNG'],
        ];
    }

    public function testReturnsWebpUrlFromConfiguredMediaFolderOutsideRoot(): void
    {
        $mediaFolder = $this->root.'/external-media';
        $this->fileDriver->createDirectory($mediaFolder);
        $directoryList = $this->createMock(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn($this->root);
        $directoryList->method('getPath')->willReturnMap([
            [DirectoryList::MEDIA, $mediaFolder],
            [DirectoryList::STATIC_VIEW, $this->root.'/does-not-exist'],
        ]);
        $this->directoryList = $directoryList;

        $this->setImages('external-media/test.jpg', 'external-media/test.webp');
        $this->createFile('external-media/test.jpg', time() - 60);
        $this->createFile('external-media/test.webp');

        $this->assertSame(self::WEBP_URL, $this->resolve());
    }

    #[DataProvider('getDisabledFlags')]
    public function testReturnsNullWithoutResolvingUrlWhenDisabled(bool $nextGenImagesEnabled, bool $webp2Enabled): void
    {
        $this->nextGenImagesConfig = $this->createMock(NextGenImagesConfig::class);
        $this->nextGenImagesConfig->method('enabled')->willReturn($nextGenImagesEnabled);
        $this->webp2Config = $this->createMock(Webp2Config::class);
        $this->webp2Config->method('enabled')->willReturn($webp2Enabled);
        $this->urlResolver = $this->createMock(UrlResolver::class);
        $this->urlResolver->expects($this->never())->method('resolve');

        $this->assertNull($this->resolve());
    }

    /**
     * @return array<string, array<int, bool>>
     */
    public static function getDisabledFlags(): array
    {
        return [
            'NextGenImages disabled' => [false, true],
            'Webp2 disabled' => [true, false],
            'both disabled' => [false, false],
        ];
    }

    #[DataProvider('getInvalidImageUrls')]
    public function testReturnsNullForInvalidImageUrl(mixed $imageUrl): void
    {
        $this->urlResolver = $this->createMock(UrlResolver::class);
        $this->urlResolver->method('resolve')->willReturn($imageUrl);
        $this->imageFactory->expects($this->never())->method('createFromUrl');

        $this->assertNull($this->resolve());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function getInvalidImageUrls(): array
    {
        return [
            'empty string' => [''],
            'empty array' => [[]],
            'null' => [null],
            'integer' => [42],
        ];
    }

    #[DataProvider('getDisallowedSourcePaths')]
    public function testReturnsNullForDisallowedSourcePath(string $sourcePath): void
    {
        $this->setImages($sourcePath, 'pub/media/catalog/product/test.webp');
        $this->fileDriver->createDirectory($this->root.'/pub/media-copy');
        $this->createFile('pub/media/catalog/product/test.webp');
        $this->targetImageFactory->expects($this->never())->method('create');

        $this->assertNull($this->resolve());
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function getDisallowedSourcePaths(): array
    {
        return [
            'empty path' => [''],
            'gif image' => ['pub/media/catalog/product/test.gif'],
            'webp image' => ['pub/media/catalog/product/test.webp'],
            'svg image' => ['pub/media/catalog/product/test.svg'],
            'no extension' => ['pub/media/catalog/product/test'],
            'php file' => ['pub/media/catalog/product/test.php'],
            'extension in folder only' => ['pub/media/catalog/product.jpg/test'],
            'parent folder segment' => ['pub/media/../var/test.jpg'],
            'missing folder' => ['pub/media/does-not-exist/test.jpg'],
            'outside public folders' => ['var/test.jpg'],
            'sibling folder with same prefix' => ['pub/media-copy/test.jpg'],
        ];
    }

    #[DataProvider('getDisallowedTargetPaths')]
    public function testReturnsNullForDisallowedTargetPath(string $targetPath): void
    {
        $this->fileDriver->createDirectory($this->root.'/pub/media-copy');
        $this->setImages('pub/media/catalog/product/test.jpg', $targetPath);
        $this->createFile('pub/media/catalog/product/test.jpg', time() - 60);

        $this->assertNull($this->resolve());
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function getDisallowedTargetPaths(): array
    {
        return [
            'jpg target' => ['pub/media/catalog/product/test.jpg'],
            'avif target' => ['pub/media/catalog/product/test.avif'],
            'parent folder segment' => ['pub/media/../var/test.webp'],
            'outside public folders' => ['var/test.webp'],
            'sibling folder with same prefix' => ['pub/media-copy/test.webp'],
        ];
    }

    public function testReturnsNullForTargetInSymlinkedFolderOutsidePublicFolders(): void
    {
        $this->createFile('var/linked/test.webp');
        $this->createLink('var/linked', 'pub/media/linked');

        $this->setImages('pub/media/catalog/product/test.jpg', 'pub/media/linked/test.webp');
        $this->createFile('pub/media/catalog/product/test.jpg', time() - 60);

        $this->assertNull($this->resolve());
    }

    public function testReturnsNullForSourceInSymlinkedFolderOutsidePublicFolders(): void
    {
        $this->createFile('var/linked/test.jpg', time() - 60);
        $this->createFile('var/linked/test.webp');
        $this->createLink('var/linked', 'pub/media/linked');

        $this->setImages('pub/media/linked/test.jpg', 'pub/media/linked/test.webp');

        $this->assertNull($this->resolve());
    }

    public function testReturnsNullWhenWebpDoesNotExist(): void
    {
        $this->setImages('pub/media/catalog/product/test.jpg', 'pub/media/catalog/product/test.webp');
        $this->createFile('pub/media/catalog/product/test.jpg');

        $this->assertNull($this->resolve());
    }

    public function testReturnsNullWhenWebpIsOlderThanSource(): void
    {
        $this->setImages('pub/media/catalog/product/test.jpg', 'pub/media/catalog/product/test.webp');
        $this->createFile('pub/media/catalog/product/test.jpg');
        $this->createFile('pub/media/catalog/product/test.webp', time() - 3600);

        $this->assertNull($this->resolve());
    }

    public function testReturnsWebpUrlWhenSourceFileIsMissing(): void
    {
        $this->setImages('pub/media/catalog/product/test.jpg', 'pub/media/catalog/product/test.webp');
        $this->createFile('pub/media/catalog/product/test.webp');

        $this->assertSame(self::WEBP_URL, $this->resolve());
    }

    #[DataProvider('getExceptions')]
    public function testReturnsNullWhenUrlResolverThrows(Throwable $exception): void
    {
        $this->urlResolver = $this->createMock(UrlResolver::class);
        $this->urlResolver->method('resolve')->willThrowException($exception);

        $this->assertNull($this->resolve());
    }

    #[DataProvider('getExceptions')]
    public function testReturnsNullWhenImageFactoryThrows(Throwable $exception): void
    {
        $this->imageFactory->method('createFromUrl')->willThrowException($exception);

        $this->assertNull($this->resolve());
    }

    #[DataProvider('getExceptions')]
    public function testReturnsNullWhenTargetImageFactoryThrows(Throwable $exception): void
    {
        $this->createFile('pub/media/catalog/product/test.jpg');
        $this->imageFactory->method('createFromUrl')
            ->willReturn(new Image($this->root.'/pub/media/catalog/product/test.jpg', self::SOURCE_URL));
        $this->targetImageFactory->method('create')->willThrowException($exception);

        $this->assertNull($this->resolve());
    }

    /**
     * @return array<string, array<int, Throwable>>
     */
    public static function getExceptions(): array
    {
        return [
            'ConvertorException' => [new ConvertorException('convertor')],
            'LocalizedException' => [new LocalizedException(new Phrase('localized'))],
            'NotFoundException' => [new NotFoundException(new Phrase('not found'))],
            'LogicException' => [new LogicException('logic')],
        ];
    }

    private function resolve(): ?string
    {
        $resolver = new WebpUrl(
            $this->urlResolver,
            $this->nextGenImagesConfig,
            $this->webp2Config,
            $this->imageFactory,
            $this->targetImageFactory,
            $this->getFile(),
            $this->directoryList,
            $this->fileDriver
        );

        return $resolver->resolve(
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            ['file' => '/t/e/test.jpg']
        );
    }

    private function getFile(): File
    {
        $directory = $this->createMock(WriteInterface::class);
        $directory->method('getDriver')->willReturn($this->fileDriver);
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($directory);

        return new File(
            $filesystem,
            $this->createMock(Debugger::class),
            $this->createMock(UrlConvertor::class),
            $this->createMock(TargetImageFactory::class),
            $this->createMock(ImageFactory::class)
        );
    }

    private function setImages(string $sourcePath, string $targetPath): void
    {
        $sourcePath = $sourcePath === '' ? '' : $this->root.'/'.$sourcePath;
        $this->imageFactory->method('createFromUrl')->willReturn(new Image($sourcePath, self::SOURCE_URL));
        $this->targetImageFactory->method('create')
            ->willReturn(new Image($this->root.'/'.$targetPath, self::WEBP_URL));
    }

    private function createLink(string $target, string $link): void
    {
        $this->fileDriver->symlink($this->root.'/'.$target, $this->root.'/'.$link);
        $this->links[] = $this->root.'/'.$link;
    }

    private function createFile(string $relativePath, ?int $modificationTime = null): void
    {
        $path = $this->root.'/'.$relativePath;
        $this->fileDriver->createDirectory(dirname($path));
        $this->fileDriver->filePutContents($path, 'image');
        if ($modificationTime !== null) {
            $this->fileDriver->touch($path, $modificationTime);
        }
    }
}
