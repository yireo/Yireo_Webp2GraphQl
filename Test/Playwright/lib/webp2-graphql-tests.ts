import {
    test,
    expect,
    configureWebp2GraphQl,
    gotoProduct,
    queryFromPage,
    queryWithGet,
    getImages,
    getStatus,
    toWebpUrl,
    productImagesQuery,
    GraphQlResult,
} from './webp2-graphql';

const typeFieldsQuery = (typeName: string) => `{ __type(name: "${typeName}") { fields { name type { name } } } }`;

/**
 * Shared test cases for Luma and Hyva, so both themes are covered with the very same assertions
 */
export function defineWebp2GraphQlTests(theme: string) {
    test('adds url_webp as String to the media gallery types', async function ({page}) {
        await configureWebp2GraphQl(page, theme);

        for (const typeName of ['MediaGalleryInterface', 'ProductImage', 'ProductVideo']) {
            const response = await page.request.post('/graphql', {data: {query: typeFieldsQuery(typeName)}});
            const body = await response.json();
            const fields = body.data?.__type?.fields ?? [];
            const urlWebp = fields.find((field: any) => field.name === 'url_webp');
            expect(urlWebp, `Field url_webp of ${typeName}`).toBeTruthy();
            expect(urlWebp.type.name).toBe('String');
        }
    });

    test('never converts an image during a GraphQL request', async function ({page}) {
        await configureWebp2GraphQl(page, theme);

        const query = async (): Promise<GraphQlResult> => {
            const response = await page.request.post('/graphql', {data: {query: productImagesQuery}});
            return {status: response.status(), body: await response.json()};
        };

        const missingWebpUrls: string[] = [];
        for (const image of Object.values(getImages(await query()))) {
            const webpUrl = toWebpUrl(image.url);
            if (await getStatus(page, webpUrl) === 404) {
                expect(image.url_webp, `url_webp without ${webpUrl}`).toBeNull();
                missingWebpUrls.push(webpUrl);
            }
        }

        test.skip(missingWebpUrls.length === 0, 'All WebP images already exist, so a conversion can not be detected');

        for (let i = 0; i < 3; i++) {
            await query();
            await queryWithGet(page, productImagesQuery);
        }

        for (const webpUrl of missingWebpUrls) {
            expect(await getStatus(page, webpUrl), `${webpUrl} was created by a GraphQL request`).toBe(404);
        }
    });

    test('returns the WebP image that the storefront has created, and null otherwise', async function ({page, pageErrors}) {
        await configureWebp2GraphQl(page, theme);
        await gotoProduct(page);

        const images = getImages(await queryFromPage(page, productImagesQuery));
        let existingWebpImages = 0;
        for (const [field, image] of Object.entries(images)) {
            const webpUrl = toWebpUrl(image.url);
            const response = await page.request.get(webpUrl);
            if (response.status() === 200 && (response.headers()['content-type'] ?? '').includes('image/webp')) {
                existingWebpImages++;
                expect(image.url_webp, `url_webp of ${field}`).toBe(webpUrl);
            } else {
                expect(image.url_webp, `url_webp of ${field} without ${webpUrl}`).toBeNull();
            }
        }

        expect(pageErrors).toEqual([]);
        test.skip(existingWebpImages === 0, 'The storefront did not create any WebP image (no convertor available?)');
    });

    for (const [name, config] of Object.entries({
        'Yireo_Webp2': {'yireo_webp2/settings/enabled': 0},
        'Yireo_NextGenImages': {'yireo_nextgenimages/settings/enabled': 0},
    })) {
        test(`returns null for every url_webp when ${name} is disabled`, async function ({page}) {
            await configureWebp2GraphQl(page, theme);
            await gotoProduct(page);
            const enabledImages = getImages(await queryFromPage(page, productImagesQuery));

            await configureWebp2GraphQl(page, theme, config);
            await gotoProduct(page);
            const disabledImages = getImages(await queryFromPage(page, productImagesQuery));

            expect(Object.keys(disabledImages)).toEqual(Object.keys(enabledImages));
            for (const [field, image] of Object.entries(disabledImages)) {
                expect(image.url, `url of ${field}`).toBe(enabledImages[field].url);
                expect(image.url_webp, `url_webp of ${field}`).toBeNull();
            }
        });
    }

    test('returns the same result for a GET request as for a POST request', async function ({page}) {
        await configureWebp2GraphQl(page, theme);
        await gotoProduct(page);

        const postResult = await queryFromPage(page, productImagesQuery);
        const getResult = await queryWithGet(page, productImagesQuery);

        expect(getImages(getResult)).toEqual(getImages(postResult));
    });

    test('sends the query from the page without CSP violations', async function ({page, pageErrors}) {
        await configureWebp2GraphQl(page, theme);
        await gotoProduct(page);

        getImages(await queryFromPage(page, productImagesQuery));

        expect(pageErrors).toEqual([]);
    });
}
