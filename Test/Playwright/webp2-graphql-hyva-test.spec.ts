import {test, HYVA_THEME} from '@yireo-webp2-graphql/webp2-graphql';
import {defineWebp2GraphQlTests} from '@yireo-webp2-graphql/webp2-graphql-tests';

test.describe('WebP2 GraphQL (Hyva)', function () {
    defineWebp2GraphQlTests(HYVA_THEME);
});
