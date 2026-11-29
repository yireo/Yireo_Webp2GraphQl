<?php declare(strict_types=1);

namespace Yireo\Webp2GraphQl\Test\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use Yireo\IntegrationTestHelper\Test\Integration\GraphQlTestCase;

class SchemaTest extends GraphQlTestCase
{
    /**
     * @magentoAppArea graphql
     * @magentoAppIsolation enabled
     */
    #[DataProvider('getTypesWithUrlWebp')]
    public function testUrlWebpIsAStringFieldOfType(string $typeName): void
    {
        $query = '{ __type(name: "'.$typeName.'") { name fields { name type { kind name } } } }';
        $data = $this->getGraphQlQueryData($query);
        $this->assertArrayNotHasKey('errors', $data, var_export($data, true));
        $this->assertNotNull($data['data']['__type'], 'Type '.$typeName.' not found');

        $fields = array_column($data['data']['__type']['fields'], 'type', 'name');
        $this->assertArrayHasKey('url', $fields);
        $this->assertArrayHasKey('url_webp', $fields);
        $this->assertSame(['kind' => 'SCALAR', 'name' => 'String'], $fields['url_webp']);
    }

    /**
     * @return array<int, array<int, string>>
     */
    public static function getTypesWithUrlWebp(): array
    {
        return [
            ['MediaGalleryInterface'],
            ['ProductImage'],
            ['ProductVideo'],
        ];
    }
}
