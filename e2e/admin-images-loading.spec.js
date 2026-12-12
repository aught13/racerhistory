import { test, expect } from "@playwright/test";
import { loginToAdmin } from "./support/auth.js";

/**
 * Navigate to the admin images index and return the ID of the first image.
 * Returns null if no images are found.
 */
async function getFirstImageId(page) {
    // Use domcontentloaded — the images index fires AJAX for DataTables and never
    // reaches networkidle, so waiting for networkidle would always time out.
    await page.goto("/admin/images", { waitUntil: "domcontentloaded" });

    // Wait for at least one Edit link to appear (DataTable may need to render)
    const editLink = page.locator('a[href*="/admin/images/edit/"]').first();
    try {
        await editLink.waitFor({ state: "visible", timeout: 10000 });
    } catch {
        return null;
    }

    const href = await editLink.getAttribute("href");
    const match = href && href.match(/\/admin\/images\/edit\/(\d+)/);

    return match ? parseInt(match[1], 10) : null;
}

test.describe("Admin image pages first-load behavior", () => {
    test.beforeEach(async ({ page }) => {
        const loggedIn = await loginToAdmin(page, { timeout: 15000 });
        let blockedFromAdmin = !loggedIn;

        if (loggedIn) {
            try {
                await page.goto("/admin/", {
                    waitUntil: "domcontentloaded",
                    timeout: 10000,
                });
            } catch {
                blockedFromAdmin = true;
            }
        }

        if (!blockedFromAdmin) {
            const loginNotice = page
                .locator("text=You must be logged in to access the admin area.")
                .first();
            blockedFromAdmin =
                (await loginNotice.count()) > 0 || page.url().includes("/login");
        }

        test.skip(blockedFromAdmin, "Could not authenticate as the e2e admin user");
    });

    test("bulk upload file selector initializes on first load", async ({ page }) => {
        await page.goto("/admin/images/bulk-upload-form", {
            waitUntil: "networkidle",
        });

        await expect(page.locator("#bulkUploadForm")).toBeVisible();

        await page.setInputFiles("#uploads", [
            {
                name: "first.png",
                mimeType: "image/png",
                buffer: Buffer.from(
                    "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO8lmpwAAAAASUVORK5CYII=",
                    "base64",
                ),
            },
            {
                name: "second.png",
                mimeType: "image/png",
                buffer: Buffer.from(
                    "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO8lmpwAAAAASUVORK5CYII=",
                    "base64",
                ),
            },
        ]);

        await expect(page.locator("#uploadAll")).toBeEnabled();
        await expect(page.locator("#fileList")).toContainText("first.png");
        await expect(page.locator("#fileList")).toContainText("second.png");
    });

    test("selecting an image updates the bulk tagging form", async ({ page }) => {
        const imageId = 2147483647;
        await page.route(`**/admin/tags/modal/images/${imageId}`, async (route) => {
            await route.fulfill({
                contentType: "text/html",
                body:
                    `<div class="modal fade" id="tag-modal-images-${imageId}" tabindex="-1" aria-hidden="true">` +
                    '<div class="modal-dialog modal-lg"><div class="modal-content">' +
                    '<div class="modal-header"><h5 class="modal-title">Manage Tags</h5>' +
                    '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>' +
                    '<div class="modal-body"><div data-tag-modal-fields="1"></div></div>' +
                    '<div class="modal-footer"><button type="button" data-action="tag-modal#save">Save Tags</button></div>' +
                    "</div></div></div>",
            });
        });
        await page.route("**/admin/images/datatables**", async (route) => {
            await route.fulfill({
                contentType: "application/json",
                body: JSON.stringify({
                    draw: 1,
                    recordsTotal: 1,
                    recordsFiltered: 1,
                    data: [
                        {
                            id: imageId,
                            select:
                                `<input type="checkbox" class="form-check-input js-admin-image-select" value="${imageId}" aria-label="Select image #${imageId}">`,
                            preview: "",
                            original_name: "bulk-tag-test.png",
                            tags: '<span class="text-muted">No tags</span>',
                            mime: "<code>image/png</code>",
                            size: "1 KB",
                            dimensions: "1x1",
                            status: '<span class="badge bg-success">active</span>',
                            actions:
                                `<div class="d-flex gap-1"><a href="/admin/images/edit/${imageId}" class="btn btn-sm btn-primary">Edit</a>` +
                                `<div class="tag-modal-trigger d-inline-block" data-controller="tag-modal" data-tag-modal-subject-value="images" data-tag-modal-subject-id-value="${imageId}" data-tag-modal-csrf-token-value="">` +
                                '<button type="button" class="btn btn-sm btn-outline-primary" data-action="click->tag-modal#open">Tag</button>' +
                                `<div id="tag-modal-host-images-${imageId}" class="tag-modal-host" data-tag-modal-target="host" aria-hidden="true"></div></div></div>`,
                        },
                    ],
                }),
            });
        });
        await page.goto("/admin/images", { waitUntil: "domcontentloaded" });
        await page.getByRole("button", { name: "Tag", exact: true }).click();
        await expect(page.locator(".modal .modal-title")).toHaveText("Manage Tags");
        await page.locator(".modal .btn-close").click();
        await expect(page.locator(".modal")).toBeHidden();
        await page.locator('[data-admin-index-table-target="bulkTagModeButton"]').click();

        const imageCheckbox = page.locator(".js-admin-image-select").first();
        await expect(imageCheckbox).toBeVisible();
        await imageCheckbox.check();

        await expect(
            page.locator('[data-admin-index-table-target="selectedCount"]'),
        ).toHaveText("1 image selected");
        await expect(
            page.locator('[data-admin-index-table-target="selectedImageIds"]'),
        ).not.toHaveValue("");

        await page.locator('textarea[name="tags"]').fill("bulk-selection-check");
        const applyButton = page.locator(
            '[data-admin-index-table-target="bulkTagButton"]',
        );
        await expect(applyButton).toBeEnabled();

        await page
            .locator('[data-admin-index-table-target="clearSelectionButton"]')
            .click();
        await expect(
            page.locator('[data-admin-index-table-target="selectedCount"]'),
        ).toHaveText("0 images selected");
        await expect(
            page.locator('[data-admin-index-table-target="selectedImageIds"]'),
        ).toHaveValue("");
        await expect(imageCheckbox).not.toBeChecked();
        await expect(applyButton).toBeDisabled();

        await imageCheckbox.check();
        await page.locator('textarea[name="tags"]').fill("bulk-selection-check");
        await expect(applyButton).toBeEnabled();
        await applyButton.click();

        await expect(page).toHaveURL(/\/admin\/images$/);
        await expect(
            page.getByText(
                "One or more selected images or tags are unavailable. No tags were changed.",
            ),
        ).toBeVisible();
    });

    test("crop thumb tools initialize on first load", async ({ page }) => {
        test.setTimeout(60000);
        const imageId = await getFirstImageId(page);
        test.skip(imageId === null, "No images available in this environment");

        await page.goto(`/admin/images/crop-thumb/${imageId}`, {
            waitUntil: "domcontentloaded",
        });

        // Verify we landed on the crop-thumb page (not redirected)
        await expect(page).toHaveURL(/\/admin\/images\/crop-thumb\/\d+/);

        await expect(page.locator("#crop-container")).toBeVisible();
        await expect(page.locator("#crop-image")).toBeVisible();
        await expect(page.locator("#preview-canvas")).toBeVisible();

        // Verify Stimulus initialization populated crop inputs.
        await expect(page.locator("#crop_width")).not.toHaveValue("0", {
            timeout: 5000,
        });
        await expect(page.locator("#crop_height")).not.toHaveValue("0", {
            timeout: 5000,
        });

        // Verify the reset action remains wired through Stimulus.
        await page.click('button:has-text("Reset")');
        await expect(page.locator("#crop_width")).not.toHaveValue("0", {
            timeout: 5000,
        });
    });

    test("manipulate tools initialize on first load", async ({ page }) => {
        test.setTimeout(60000);
        const imageId = await getFirstImageId(page);
        test.skip(imageId === null, "No images available in this environment");

        await page.goto(`/admin/images/manipulate/${imageId}`, {
            waitUntil: "domcontentloaded",
        });

        // Verify we landed on the manipulate page (not redirected)
        await expect(page).toHaveURL(/\/admin\/images\/manipulate\/\d+/);

        await expect(page.locator("#previewCanvas")).toBeVisible();
        await expect(page.locator("#sourceImage")).toBeAttached();

        // Verify manipulation controls are wired via Stimulus actions.
        await expect(page.locator("#rotate")).toHaveValue("0");
        await page.click('button[data-admin-image-manipulate-degrees-param="90"]');
        await expect(page.locator("#rotate")).toHaveValue("90");
        await page.fill("#rotate", "12");
        await page.dispatchEvent("#rotate", "input");
        await expect(page.locator("#rotate-range")).toHaveValue("12");
    });
});
