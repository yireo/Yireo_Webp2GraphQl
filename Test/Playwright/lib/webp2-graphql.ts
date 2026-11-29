import {test as baseTest, expect, Page} from '@playwright/test';

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export const PRODUCT_SKU = 'yireo-webp2-graphql-product';

/**
 * A dedicated SKU without images makes the configure endpoint create a product that only has placeholder images
 */
export const PRODUCT = {sku: PRODUCT_SKU, name: 'Yireo WebP2 GraphQL Product'};

export const PRODUCT_URL = '/' + PRODUCT_SKU + '.html';

export const IMAGE_FIELDS = ['image', 'small_image', 'thumbnail'];

export const defaultConfig = {
    'yireo_webp2/settings/enabled': 1,
    'yireo_nextgenimages/settings/enabled': 1,
    'yireo_nextgenimages/settings/convert_images': 1,
    'yireo_nextgenimages/settings/target_directory': 'same_as_source',
    'yireo_nextgenimages/settings/hash': 0,
    'dev/static/sign': 0,
};

/**
 * The product is loaded through the `route` query, because the configure endpoint does not reindex the search index
 */
export const productImagesQuery = `{
  route(url: "${PRODUCT_SKU}.html") {
    __typename
    ... on ProductInterface {
      sku
      image { url url_webp }
      small_image { url url_webp }
      thumbnail { url url_webp }
      media_gallery { url url_webp }
    }
  }
}`;

export type GraphQlResult = {
    status: number,
    body: any,
};

export type ImageData = {
    url: string,
    url_webp: string | null,
};

const token = () => process.env.TEST_TOKEN;

/**
 * Configure the store via the Loki_FunctionalTests endpoint
 *
 * The endpoint resets the theme to Magento/luma when `theme` is missing, so the theme is passed with every call.
 */
export async function configureWebp2GraphQl(page: Page, theme: string, config: Record<string, any> = {}) {
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {
            config: JSON.stringify({theme, product: PRODUCT, config: {...defaultConfig, ...config}}),
        },
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    if (data.error) {
        throw new Error('Configure error: ' + data.error);
    }

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    baseTest.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);
    expect(data.result?.product?.errors ?? [], 'Configure product errors').toEqual([]);
}

export async function gotoProduct(page: Page) {
    const response = await page.goto(PRODUCT_URL, {waitUntil: 'load'});
    expect(response, 'Product page response').not.toBeNull();
    expect(response!.status(), 'Status of product page ' + PRODUCT_URL).toBe(200);
}

/**
 * Send a GraphQL query from within the page, so that the same origin and the CSP of the theme apply
 */
export async function queryFromPage(page: Page, query: string): Promise<GraphQlResult> {
    return page.evaluate(async (query: string) => {
        const response = await fetch('/graphql', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
            body: JSON.stringify({query}),
        });

        return {status: response.status, body: await response.json()};
    }, query);
}

export async function queryWithGet(page: Page, query: string): Promise<GraphQlResult> {
    const response = await page.request.get('/graphql?query=' + encodeURIComponent(query), {
        headers: {'Accept': 'application/json'},
    });

    return {status: response.status(), body: await response.json()};
}

export function getProductData(result: GraphQlResult): any {
    expect(result.status).toBe(200);
    expect(result.body.errors, JSON.stringify(result.body)).toBeUndefined();

    const product = result.body.data?.route;
    expect(product, 'Product route (was the product created by the configure endpoint?)').toBeTruthy();
    expect(product.sku).toBe(PRODUCT_SKU);

    return product;
}

/**
 * Return all objects with `url` and `url_webp` of the product, keyed by their field name
 */
export function getImages(result: GraphQlResult): Record<string, ImageData> {
    const product = getProductData(result);
    const images: Record<string, ImageData> = {};
    for (const field of IMAGE_FIELDS) {
        images[field] = product[field];
    }

    product.media_gallery.forEach((image: ImageData, index: number) => {
        images['media_gallery.' + index] = image;
    });

    return images;
}

export function toWebpUrl(url: string): string {
    return url.replace(/\.(jpg|jpeg|png)$/i, '.webp');
}

export async function getStatus(page: Page, url: string): Promise<number> {
    return (await page.request.get(url, {maxRedirects: 0})).status();
}

export const test = baseTest.extend<{ pageErrors: string[] }>({
    pageErrors: async ({page}, use) => {
        const pageErrors: string[] = [];
        page.on('pageerror', error => pageErrors.push(error.message));
        page.on('console', message => {
            if (message.type() === 'error' && /content security policy/i.test(message.text())) {
                pageErrors.push(message.text());
            }
        });
        await use(pageErrors);
    },
});

export {expect};
