import {test, LUMA_THEME} from '@yireo-webp2-graphql/webp2-graphql';
import {defineWebp2GraphQlTests} from '@yireo-webp2-graphql/webp2-graphql-tests';

test.describe('WebP2 GraphQL (Luma)', function () {
    defineWebp2GraphQlTests(LUMA_THEME);
});
