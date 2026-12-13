/* global File, afterEach, beforeEach, describe, expect, global, jest, test */

import { Application } from "@hotwired/stimulus";

import AdminImageBulkUploadController from "../controllers/admin_image_bulk_upload_controller.js";
import TagModalController from "../controllers/tag_modal_controller.js";

const flushPromises = async () => {
    await Promise.resolve();
    await Promise.resolve();
};

describe("admin-image-bulk-upload controller", () => {
    let application;

    beforeEach(() => {
        document.body.innerHTML = `
            <div
                data-controller="admin-image-bulk-upload"
                data-admin-image-bulk-upload-csrf-token-value="test-csrf-token"
                data-admin-image-bulk-upload-chunk-size-value="2"
            >
                <form
                    id="bulkUploadForm"
                    action="/admin/images/bulk-upload"
                    data-admin-image-bulk-upload-target="form"
                >
                    <input
                        type="file"
                        id="uploads"
                        name="uploads[]"
                        multiple
                        data-admin-image-bulk-upload-target="uploadsInput"
                        data-action="change->admin-image-bulk-upload#fileSelectionChanged"
                    />
                    <input type="text" id="photoCredit" name="photo_credit" />
                    <div id="fileList" data-admin-image-bulk-upload-target="fileList"></div>
                    <button
                        id="uploadAll"
                        type="button"
                        disabled
                        data-admin-image-bulk-upload-target="uploadButton"
                        data-action="click->admin-image-bulk-upload#uploadAll"
                    >
                        <span class="label" data-admin-image-bulk-upload-target="buttonLabel">Upload Selected</span>
                        <span class="spinner-border d-none" data-admin-image-bulk-upload-target="buttonSpinner"></span>
                    </button>
                    <div id="uploadStatus" data-admin-image-bulk-upload-target="uploadStatus"></div>
                </form>
                <section id="postUploadSection" hidden data-admin-image-bulk-upload-target="postUploadSection">
                    <button
                        id="bulkTagModeButton"
                        type="button"
                        data-admin-image-bulk-upload-target="bulkTagModeButton"
                        data-action="click->admin-image-bulk-upload#toggleBulkTagMode"
                    >Tag Multiple</button>
                    <div id="bulkTagPanel" hidden data-admin-image-bulk-upload-target="bulkTagPanel">
                        <form
                            id="bulkUploadTagsForm"
                            action="/admin/images/bulk-tags"
                            data-admin-image-bulk-upload-target="bulkTagForm"
                            data-action="submit->admin-image-bulk-upload#applyBulkTags"
                        >
                            <input type="hidden" name="image_ids" value="" data-admin-image-bulk-upload-target="selectedImageIds" />
                            <textarea name="tags"></textarea>
                            <span data-admin-image-bulk-upload-target="selectedCount">0 images selected</span>
                            <button type="button" data-admin-image-bulk-upload-target="clearSelectionButton" data-action="click->admin-image-bulk-upload#clearBulkTagSelection" disabled>Clear</button>
                            <button type="submit" data-admin-image-bulk-upload-target="applyBulkTagsButton" disabled>Apply tags</button>
                        </form>
                        <div data-admin-image-bulk-upload-target="bulkTagStatus"></div>
                        <div id="bulkTagConflictContainer" hidden data-admin-image-bulk-upload-target="bulkTagConflictContainer"></div>
                    </div>
                </section>
            </div>
        `;

        global.fetch = jest.fn();

        application = Application.start();
        application.register(
            "admin-image-bulk-upload",
            AdminImageBulkUploadController,
        );
    });

    afterEach(() => {
        if (application) {
            application.stop();
            application = null;
        }

        jest.restoreAllMocks();
        delete global.fetch;
        document.body.innerHTML = "";
    });

    test("renders selected files and enables upload button", () => {
        const input = document.getElementById("uploads");
        const uploadButton = document.getElementById("uploadAll");

        const files = [
            new File(["abc"], "first.png", { type: "image/png" }),
            new File(["def"], "second.png", { type: "image/png" }),
        ];

        Object.defineProperty(input, "files", {
            configurable: true,
            value: files,
        });
        input.dispatchEvent(new Event("change", { bubbles: true }));

        expect(uploadButton.disabled).toBe(false);
        expect(document.querySelectorAll("#fileList .col-12")).toHaveLength(2);
    });

    test("uploads in chunks and shows success status", async () => {
        fetch.mockResolvedValue({
            headers: { get: () => "application/json" },
            json: async () => ({
                results: [{ success: true, name: "first.png" }],
            }),
        });

        const input = document.getElementById("uploads");
        document.getElementById("photoCredit").value = "Team Photographer";
        const files = [
            new File(["a"], "first.png", { type: "image/png" }),
            new File(["b"], "second.png", { type: "image/png" }),
            new File(["c"], "third.png", { type: "image/png" }),
        ];
        Object.defineProperty(input, "files", {
            configurable: true,
            value: files,
        });
        input.dispatchEvent(new Event("change", { bubbles: true }));

        document.getElementById("uploadAll").click();
        await flushPromises();
        await flushPromises();

        expect(fetch.mock.calls).toHaveLength(2);
        expect(fetch.mock.calls[0][0]).toContain("/admin/images/bulk-upload");
        expect(
            fetch.mock.calls.map(([, options]) =>
                options.body.get("photo_credit"),
            ),
        ).toEqual(["Team Photographer", "Team Photographer"]);
    });

    test("post-upload bulk tagging is hidden until success and applies to selected images", async () => {
        const controller = application.controllers.find(
            (item) => item.identifier === "admin-image-bulk-upload",
        );
        const input = document.getElementById("uploads");
        Object.defineProperty(input, "files", {
            configurable: true,
            value: [new File(["a"], "uploaded.png", { type: "image/png" })],
        });
        input.dispatchEvent(new Event("change", { bubbles: true }));

        expect(document.getElementById("postUploadSection").hidden).toBe(true);
        expect(
            document.querySelector("#uploadStatus .tag-modal-trigger"),
        ).toBeNull();

        fetch
            .mockResolvedValueOnce({
                headers: { get: () => "application/json" },
                json: async () => ({
                    success: true,
                    results: [
                        {
                            success: true,
                            name: "uploaded.png",
                            image: { id: 123 },
                        },
                    ],
                }),
            })
            .mockResolvedValueOnce({
                ok: true,
                headers: { get: () => "application/json" },
                json: async () => ({ success: true, updatedCount: 1 }),
            });

        document.getElementById("uploadAll").click();
        await flushPromises();
        await flushPromises();

        expect(document.getElementById("postUploadSection").hidden).toBe(false);
        const editTagsButton = document.querySelector(
            "#uploadStatus .tag-modal-trigger button",
        );
        expect(editTagsButton.textContent).toBe("Edit Tags");
        expect(
            editTagsButton
                .closest(".tag-modal-trigger")
                .getAttribute("data-tag-modal-csrf-token-value"),
        ).toBe("test-csrf-token");

        const modeButton = document.getElementById("bulkTagModeButton");
        modeButton.click();
        await flushPromises();
        expect(document.getElementById("bulkTagPanel").hidden).toBe(false);

        const imageCheckbox = document.querySelector(
            ".js-bulk-upload-image-select",
        );
        expect(imageCheckbox).not.toBeNull();
        imageCheckbox.checked = true;
        imageCheckbox.dispatchEvent(new Event("change", { bubbles: true }));
        await flushPromises();

        expect(document.querySelector('[name="image_ids"]').value).toBe("123");
        expect(
            document.querySelector(
                '[data-admin-image-bulk-upload-target="selectedCount"]',
            ).textContent,
        ).toBe("1 image selected");

        document.querySelector(
            "#bulkUploadTagsForm textarea[name='tags']",
        ).value = "upload-shared-tag";
        document
            .getElementById("bulkUploadTagsForm")
            .dispatchEvent(
                new Event("submit", { bubbles: true, cancelable: true }),
            );
        await flushPromises();
        await flushPromises();

        expect(fetch.mock.calls[1][0]).toContain("/admin/images/bulk-tags");
        expect(fetch.mock.calls[1][1].body.get("image_ids")).toBe("123");
        expect(fetch.mock.calls[1][1].body.get("tags")).toBe(
            "upload-shared-tag",
        );
        expect(fetch.mock.calls[1][1].headers["X-CSRF-Token"]).toBe(
            "test-csrf-token",
        );
        expect(
            document.querySelector(
                '[data-admin-image-bulk-upload-target="bulkTagStatus"]',
            ).textContent,
        ).toContain("Tags applied to 1 image(s).");
        expect(imageCheckbox.checked).toBe(false);
        expect(document.querySelector('[name="image_ids"]').value).toBe("");
        expect(controller.selectedUploadedImageIds.size).toBe(0);
    });

    test("bulk tag conflict markup can be resolved without leaving upload results", async () => {
        const controller = application.controllers.find(
            (item) => item.identifier === "admin-image-bulk-upload",
        );
        const results = [
            { success: true, name: "uploaded.png", image: { id: 55 } },
        ];
        controller.showStatus(
            "success",
            "Uploaded.",
            controller.buildDetails(results),
        );
        controller.setUploadedImageIds(["55"]);
        controller.toggleBulkTagMode({ preventDefault: jest.fn() });
        const imageCheckbox = document.querySelector(
            ".js-bulk-upload-image-select",
        );
        imageCheckbox.checked = true;
        controller.handleUploadedImageSelection({ target: imageCheckbox });
        await flushPromises();
        expect(controller.selectedUploadedImageIds.has("55")).toBe(true);

        const conflictForm =
            '<form id="image-bulk-tag-conflicts-form" action="/admin/images/bulk-tags" data-action="submit->admin-image-bulk-upload#applyBulkTagConflicts">' +
            '<input name="image_ids" value="55"><input name="tag_data" value="{}">' +
            '<input name="confirm_conflicts" value="1">' +
            '<select name="resolutions[55][team]"><option value="update" selected>Update</option></select>' +
            '<button type="submit">Apply resolved tags</button></form>';
        fetch
            .mockResolvedValueOnce({
                status: 409,
                ok: false,
                headers: { get: () => "text/html; charset=utf-8" },
                text: async () => conflictForm,
            })
            .mockResolvedValueOnce({
                status: 200,
                ok: true,
                headers: { get: () => "application/json" },
                json: async () => ({ success: true, updatedCount: 1 }),
            });

        await controller.applyBulkTags({ preventDefault: jest.fn() });
        await flushPromises();
        expect(
            document.getElementById("bulkTagConflictContainer").innerHTML,
        ).toContain("image-bulk-tag-conflicts-form");

        const resolutionForm = document.getElementById(
            "image-bulk-tag-conflicts-form",
        );
        resolutionForm.dispatchEvent(
            new Event("submit", { bubbles: true, cancelable: true }),
        );
        await flushPromises();
        await flushPromises();

        expect(fetch.mock.calls[1][1].body.get("confirm_conflicts")).toBe("1");
        expect(fetch.mock.calls[1][1].body.get("resolutions[55][team]")).toBe(
            "update",
        );
        expect(
            document.getElementById("bulkTagConflictContainer").innerHTML,
        ).toBe("");
        expect(document.getElementById("uploadStatus").textContent).toContain(
            "uploaded.png",
        );
    });

    test("duplicate upload results keep one image selected while any matching row remains checked", () => {
        const controller = application.controllers.find(
            (item) => item.identifier === "admin-image-bulk-upload",
        );
        const results = [
            { success: true, name: "first.png", image: { id: 77 } },
            { success: true, name: "duplicate.png", image: { id: 77 } },
        ];
        controller.showStatus(
            "success",
            "Uploaded.",
            controller.buildDetails(results),
        );
        controller.setUploadedImageIds(["77", "77"]);
        controller.toggleBulkTagMode({ preventDefault: jest.fn() });

        const checkboxes = Array.from(
            document.querySelectorAll(".js-bulk-upload-image-select"),
        );
        checkboxes[0].checked = true;
        controller.handleUploadedImageSelection({ target: checkboxes[0] });
        checkboxes[1].checked = true;
        controller.handleUploadedImageSelection({ target: checkboxes[1] });
        checkboxes[0].checked = false;
        controller.handleUploadedImageSelection({ target: checkboxes[0] });

        expect(controller.selectedUploadedImageIds).toEqual(new Set(["77"]));
        expect(document.querySelector('[name="image_ids"]').value).toBe("77");
        expect(
            document.querySelector(
                '[data-admin-image-bulk-upload-target="selectedCount"]',
            ).textContent,
        ).toBe("1 image selected");
    });

    test("bulk tagging guards invalid selections and surfaces server errors", async () => {
        const controller = application.controllers.find(
            (item) => item.identifier === "admin-image-bulk-upload",
        );
        controller.toggleBulkTagMode({ preventDefault: jest.fn() });
        expect(controller.bulkTagModeActive).toBe(false);

        await controller.applyBulkTags({ preventDefault: jest.fn() });
        expect(
            document.querySelector(
                '[data-admin-image-bulk-upload-target="bulkTagStatus"]',
            ).textContent,
        ).toContain("Select at least one uploaded image.");

        controller.setUploadedImageIds(["55", "invalid"]);
        controller.selectedUploadedImageIds.add("55");
        controller.updateBulkTagSelection();
        const invalidCheckbox = document.createElement("input");
        invalidCheckbox.type = "checkbox";
        invalidCheckbox.className = "js-bulk-upload-image-select";
        invalidCheckbox.value = "99";
        invalidCheckbox.checked = true;
        controller.bulkTagModeActive = true;
        controller.handleUploadedImageSelection({ target: invalidCheckbox });
        expect(invalidCheckbox.checked).toBe(false);

        fetch.mockResolvedValueOnce({
            status: 422,
            ok: false,
            headers: { get: () => "application/json" },
            json: async () => ({
                success: false,
                error: "The selected tags are invalid.",
            }),
        });
        await controller.applyBulkTags({ preventDefault: jest.fn() });
        expect(
            document.querySelector(
                '[data-admin-image-bulk-upload-target="bulkTagStatus"]',
            ).textContent,
        ).toContain("The selected tags are invalid.");

        controller.bulkTagConflictContainerTarget.innerHTML =
            "<p>Pending conflict review</p>";
        controller.bulkTagConflictContainerTarget.hidden = false;
        controller.cancelBulkTagConflicts({ preventDefault: jest.fn() });
        expect(controller.bulkTagConflictContainerTarget.innerHTML).toBe("");
        expect(controller.bulkTagConflictContainerTarget.hidden).toBe(true);
        expect(controller.selectedUploadedImageIds).toEqual(new Set(["55"]));
    });

    test("shows an error when no files are selected", async () => {
        document.getElementById("uploadAll").removeAttribute("disabled");
        document.getElementById("uploadAll").click();
        await flushPromises();
        await flushPromises();

        expect(global.fetch).not.toHaveBeenCalled();
        expect(document.getElementById("uploadStatus").textContent).toContain(
            "Please choose at least one image file.",
        );
    });

    test("shows a warning when some chunk uploads fail", async () => {
        fetch
            .mockResolvedValueOnce({
                headers: { get: () => "application/json" },
                json: async () => ({
                    results: [{ success: true, name: "first.png" }],
                }),
            })
            .mockResolvedValueOnce({
                headers: { get: () => "application/json" },
                json: async () => ({
                    results: [
                        {
                            success: false,
                            name: "third.png",
                            error: "Failed validation",
                        },
                    ],
                }),
            });

        const input = document.getElementById("uploads");
        const files = [
            new File(["a"], "first.png", { type: "image/png" }),
            new File(["b"], "second.png", { type: "image/png" }),
            new File(["c"], "third.png", { type: "image/png" }),
        ];
        Object.defineProperty(input, "files", {
            configurable: true,
            value: files,
        });
        input.dispatchEvent(new Event("change", { bubbles: true }));

        document.getElementById("uploadAll").click();
        await flushPromises();
        await flushPromises();
        await flushPromises();

        expect(document.getElementById("uploadStatus").textContent).toContain(
            "Some images uploaded; some failed.",
        );
        expect(document.getElementById("uploadStatus").innerHTML).toContain(
            "Failed validation",
        );
    });

    test("reports non-json and unexpected upload errors", async () => {
        fetch
            .mockResolvedValueOnce({
                headers: { get: () => "text/html" },
                status: 413,
                text: async () => "<html>payload too large</html>",
            })
            .mockRejectedValueOnce(new Error("boom"));

        const input = document.getElementById("uploads");
        const files = [
            new File(["a"], "first.png", { type: "image/png" }),
            new File(["b"], "second.png", { type: "image/png" }),
        ];
        Object.defineProperty(input, "files", {
            configurable: true,
            value: files,
        });
        input.dispatchEvent(new Event("change", { bubbles: true }));

        document.getElementById("uploadAll").click();
        await flushPromises();

        expect(document.getElementById("uploadStatus").textContent).toContain(
            "Upload request was too large for the server.",
        );

        document.getElementById("uploadAll").click();
        await flushPromises();

        expect(document.getElementById("uploadStatus").textContent).toContain(
            "Unexpected error while uploading.",
        );
    });

    test("Apply Tags trigger fetches modal markup on each click (re-fetches after save)", async () => {
        application.register("tag-modal", TagModalController);

        const controller = application.controllers.find(
            (c) => c.identifier === "admin-image-bulk-upload",
        );

        let modalFetchCount = 0;
        global.fetch = jest.fn(async (url) => {
            const s = String(url);
            if (s.includes("/admin/tags/modal/images/100")) {
                modalFetchCount += 1;
                return {
                    ok: true,
                    text: async () =>
                        `<div class="modal" id="tag-modal-images-100"><div class="modal-dialog"><div class="modal-content"><button data-action="tag-modal#save">Save Tags</button><div data-tag-modal-fields="1" data-apply-url="/admin/tags/apply/images/100"><input name="tags" value="" /></div></div></div></div>`,
                };
            }
            if (s.includes("/admin/tags/apply/images/100")) {
                return {
                    ok: true,
                    json: async () => ({
                        tags: [{ name: "t1" }],
                        formFields: { tags: "t1" },
                    }),
                };
            }

            return { ok: true, json: async () => ({ results: [] }) };
        });

        // Inject details with a successful image result that includes an image id.
        const detailsHtml = controller.buildDetails([
            { success: true, image: { id: 100 }, name: "first.png" },
        ]);
        controller.uploadStatusTarget.innerHTML = detailsHtml;
        await flushPromises();

        const triggerButton = document.querySelector(
            ".tag-modal-trigger button",
        );
        expect(triggerButton).not.toBeNull();

        // First click -> should fetch modal markup once.
        triggerButton.click();
        await flushPromises();
        expect(modalFetchCount).toBe(1);

        const triggerRoot = document.querySelector(".tag-modal-trigger");
        expect(
            triggerRoot.querySelector('[data-tag-modal-target="host"]'),
        ).not.toBeNull();
        const tagCtrl =
            (application.getControllerForElementAndIdentifier &&
                application.getControllerForElementAndIdentifier(
                    triggerRoot,
                    "tag-modal",
                )) ||
            application.controllers.find(
                (c) =>
                    c.identifier === "tag-modal" && c.element === triggerRoot,
            );

        expect(tagCtrl).toBeDefined();

        // Save via controller -> triggers apply fetch and removal of modal DOM.
        await tagCtrl.save();
        await flushPromises();
        expect(document.getElementById("tag-modal-images-100")).toBeNull();
        const applyRequest = global.fetch.mock.calls.find(([url]) =>
            String(url).includes("/admin/tags/apply/images/100"),
        );
        expect(applyRequest[1].headers["X-CSRF-Token"]).toBe("test-csrf-token");

        // Second click -> should fetch modal markup again.
        triggerButton.click();
        await flushPromises();
        expect(modalFetchCount).toBe(2);
    });
});

describe("admin-image-bulk-upload controller branch coverage", () => {
    let application;

    const renderFixture = ({
        includeFormTarget = true,
        includeUploadsInputTarget = true,
        includeFileListTarget = true,
        includeUploadButtonTarget = true,
        includeUploadStatusTarget = true,
        includeButtonLabelTarget = true,
        includeButtonSpinnerTarget = true,
        chunkSizeValue = "2",
        includeActionAttribute = true,
    } = {}) => {
        document.body.innerHTML = `
            <form
                id="bulkUploadForm"
                ${includeActionAttribute ? 'action="/admin/images/bulk-upload"' : ""}
                data-controller="admin-image-bulk-upload"
                ${includeFormTarget ? 'data-admin-image-bulk-upload-target="form"' : ""}
                data-admin-image-bulk-upload-chunk-size-value="${chunkSizeValue}"
            >
                <input
                    type="file"
                    id="uploads"
                    name="uploads[]"
                    multiple
                    ${includeUploadsInputTarget ? 'data-admin-image-bulk-upload-target="uploadsInput"' : ""}
                    data-action="change->admin-image-bulk-upload#fileSelectionChanged"
                />
                <div id="fileList" ${includeFileListTarget ? 'data-admin-image-bulk-upload-target="fileList"' : ""}></div>
                <button
                    id="uploadAll"
                    type="button"
                    disabled
                    ${includeUploadButtonTarget ? 'data-admin-image-bulk-upload-target="uploadButton"' : ""}
                    data-action="click->admin-image-bulk-upload#uploadAll"
                >
                    <span class="label" ${includeButtonLabelTarget ? 'data-admin-image-bulk-upload-target="buttonLabel"' : ""}>Upload Selected</span>
                    <span class="spinner-border d-none" ${includeButtonSpinnerTarget ? 'data-admin-image-bulk-upload-target="buttonSpinner"' : ""}></span>
                </button>
                <div id="uploadStatus" ${includeUploadStatusTarget ? 'data-admin-image-bulk-upload-target="uploadStatus"' : ""}></div>
            </form>
        `;
    };

    const startController = async (options = {}) => {
        if (application) {
            application.stop();
            application = null;
        }

        renderFixture(options);

        application = Application.start();
        application.register(
            "admin-image-bulk-upload",
            AdminImageBulkUploadController,
        );

        const root = document.querySelector(
            '[data-controller="admin-image-bulk-upload"]',
        );
        for (let i = 0; i < 4; i += 1) {
            const controller =
                application.getControllerForElementAndIdentifier(
                    root,
                    "admin-image-bulk-upload",
                ) ||
                application.controllers.find(
                    (item) => item.identifier === "admin-image-bulk-upload",
                );
            if (controller) {
                return controller;
            }

            await Promise.resolve();
        }

        return undefined;
    };

    beforeEach(() => {
        global.fetch = jest.fn();
    });

    afterEach(() => {
        if (application) {
            application.stop();
            application = null;
        }

        jest.restoreAllMocks();
        delete global.fetch;
        document.body.innerHTML = "";
    });

    test("file selection/change and render guard branches", async () => {
        const controller = await startController({
            includeFileListTarget: false,
            includeUploadButtonTarget: false,
        });

        expect(() =>
            controller.fileSelectionChanged({ target: {} }),
        ).not.toThrow();
        expect(() => controller.renderFileRows([])).not.toThrow();
        expect(controller.currentFiles()).toEqual([]);
    });

    test("chunk size/default helpers and status/detail guards", async () => {
        const controller = await startController({
            includeUploadsInputTarget: false,
            includeUploadStatusTarget: false,
            includeUploadButtonTarget: false,
            includeButtonLabelTarget: false,
            includeButtonSpinnerTarget: false,
            chunkSizeValue: "0",
        });

        expect(controller.chunkSize).toBe(3);
        expect(controller.currentFiles()).toEqual([]);
        expect(() => controller.setUploadingState(true)).not.toThrow();
        expect(() => controller.setUploadingState(false)).not.toThrow();
        expect(() => controller.showStatus("danger", "hidden")).not.toThrow();
        expect(controller.buildDetails([])).toBe("");

        const details = controller.buildDetails([
            { success: true, existing: true },
            { success: false, name: "bad.png", error: "invalid" },
        ]);
        expect(details).toContain("unnamed");
        expect(details).toContain("(duplicate)");
        expect(details).toContain("invalid");
    });

    test("uploadAll handles danger and non-413 non-json branches", async () => {
        await startController();

        const input = document.getElementById("uploads");
        const files = [new File(["a"], "first.png", { type: "image/png" })];
        Object.defineProperty(input, "files", {
            configurable: true,
            value: files,
        });
        input.dispatchEvent(new Event("change", { bubbles: true }));

        fetch.mockResolvedValueOnce({
            headers: { get: () => "application/json" },
            json: async () => ({
                results: [{ success: false, name: "first.png", error: "bad" }],
            }),
        });
        document.getElementById("uploadAll").click();
        await flushPromises();
        await flushPromises();
        expect(document.getElementById("uploadStatus").textContent).toContain(
            "Upload failed.",
        );

        fetch.mockResolvedValueOnce({
            headers: { get: () => "application/json" },
            json: async () => ({
                error: "chunk failure",
            }),
        });
        document.getElementById("uploadAll").click();
        await flushPromises();
        await flushPromises();
        expect(document.getElementById("uploadStatus").innerHTML).toContain(
            "batch-1",
        );

        fetch.mockResolvedValueOnce({
            headers: { get: () => "text/html" },
            status: 500,
            text: async () => "<html>server error</html>",
        });
        document.getElementById("uploadAll").click();
        await flushPromises();
        expect(document.getElementById("uploadStatus").textContent).toContain(
            "Server returned invalid response",
        );
    });

    test("uploadChunk fallback action and non-json metadata branches", async () => {
        const controller = await startController({
            includeFormTarget: false,
            includeActionAttribute: false,
        });

        fetch.mockResolvedValueOnce({
            headers: { get: () => "text/html; charset=utf-8" },
            status: 500,
            text: async () => "x".repeat(700),
        });

        await expect(
            controller.uploadChunk(
                [new File(["a"], "first.png", { type: "image/png" })],
                3,
            ),
        ).rejects.toEqual(
            expect.objectContaining({
                name: "NonJsonResponseError",
                status: 500,
                chunkIndex: 3,
            }),
        );
        expect(fetch.mock.calls[0][0]).toContain("/admin/images/bulk-upload");

        fetch.mockResolvedValueOnce({
            headers: { get: () => "APPLICATION/JSON" },
            json: async () => ({
                results: [{ success: true, name: "ok.png" }],
            }),
        });

        await expect(
            controller.uploadChunk(
                [new File(["b"], "second.png", { type: "image/png" })],
                4,
            ),
        ).resolves.toEqual({ results: [{ success: true, name: "ok.png" }] });
    });
});
