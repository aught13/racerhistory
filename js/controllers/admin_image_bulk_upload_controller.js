import { Controller } from "@hotwired/stimulus";

const DEFAULT_CHUNK_SIZE = 3;

export default class extends Controller {
    static targets = [
        "form",
        "uploadsInput",
        "fileList",
        "uploadButton",
        "uploadStatus",
        "buttonLabel",
        "buttonSpinner",
        "postUploadSection",
        "bulkTagModeButton",
        "bulkTagPanel",
        "bulkTagForm",
        "selectedImageIds",
        "selectedCount",
        "clearSelectionButton",
        "applyBulkTagsButton",
        "bulkTagStatus",
        "bulkTagConflictContainer",
    ];

    static values = {
        chunkSize: Number,
        csrfToken: String,
    };

    connect() {
        this.uploadedImageIds = new Set();
        this.selectedUploadedImageIds = new Set();
        this.bulkTagModeActive = false;
        this.renderFileRows(this.currentFiles());
        this.syncBulkTagMode();
        this.updateBulkTagSelection();
    }

    fileSelectionChanged(event) {
        this.renderFileRows(event.target.files || []);
    }

    async uploadAll(event) {
        event.preventDefault();

        const files = this.currentFiles();
        if (!files.length) {
            this.showStatus("danger", "Please choose at least one image file.");
            return;
        }

        this.setUploadingState(true);
        this.uploadStatusTarget.innerHTML = "";
        this.setUploadedImageIds([]);
        if (this.hasBulkTagConflictContainerTarget) {
            this.bulkTagConflictContainerTarget.replaceChildren();
            this.bulkTagConflictContainerTarget.hidden = true;
        }
        this.showBulkTagStatus("", "");

        const allResults = [];
        try {
            for (let index = 0; index < files.length; index += this.chunkSize) {
                const chunk = files.slice(index, index + this.chunkSize);
                const chunkNumber = Math.floor(index / this.chunkSize) + 1;
                const data = await this.uploadChunk(chunk, chunkNumber);
                if (Array.isArray(data.results)) {
                    allResults.push(...data.results);
                } else if (data && data.error) {
                    allResults.push({
                        success: false,
                        name: `batch-${chunkNumber}`,
                        error: data.error,
                    });
                }
            }

            const successes = allResults.filter(
                (result) => result && result.success,
            );
            const failures = allResults.filter(
                (result) => !result || !result.success,
            );
            const details = this.buildDetails(allResults);
            const uploadedImageIds = successes
                .map((result) => this.getImageIdFromResult(result))
                .filter(Boolean);

            if (successes.length && failures.length === 0) {
                this.showStatus(
                    "success",
                    "All images uploaded successfully.",
                    details,
                );
            } else if (successes.length && failures.length) {
                this.showStatus(
                    "warning",
                    "Some images uploaded; some failed.",
                    details,
                );
            } else {
                this.showStatus("danger", "Upload failed.", details);
            }
            this.setUploadedImageIds(uploadedImageIds);
        } catch (error) {
            if (error && error.name === "NonJsonResponseError") {
                const status = Number(error.status || 0);
                if (status === 413) {
                    this.showStatus(
                        "danger",
                        "Upload request was too large for the server.",
                        '<div class="small">Try fewer images per batch or smaller files.</div>',
                    );
                } else {
                    this.showStatus(
                        "danger",
                        "Server returned invalid response (expected JSON, got HTML).",
                        `<div class="small">HTTP status: ${this.escapeHtml(String(status || "unknown"))}</div>`,
                    );
                }
            } else {
                this.showStatus(
                    "danger",
                    "Unexpected error while uploading.",
                    `<div class="small">${this.escapeHtml(error?.message || "Unknown error")}</div>`,
                );
            }
        } finally {
            this.setUploadingState(false);
        }
    }

    get chunkSize() {
        return this.hasChunkSizeValue && this.chunkSizeValue > 0
            ? this.chunkSizeValue
            : DEFAULT_CHUNK_SIZE;
    }

    currentFiles() {
        if (!this.hasUploadsInputTarget) {
            return [];
        }

        return Array.from(this.uploadsInputTarget.files || []);
    }

    renderFileRows(filesLike) {
        if (!this.hasFileListTarget || !this.hasUploadButtonTarget) {
            return;
        }

        const files = Array.from(filesLike || []);
        this.fileListTarget.innerHTML = "";

        if (!files.length) {
            this.uploadButtonTarget.setAttribute("disabled", "disabled");
            return;
        }

        this.uploadButtonTarget.removeAttribute("disabled");

        files.forEach((file, index) => {
            const col = document.createElement("div");
            col.className = "col-12";
            col.innerHTML =
                '<div class="border rounded p-3">' +
                '<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">' +
                "<div>" +
                "<strong>" +
                this.escapeHtml(file.name) +
                "</strong>" +
                '<div class="text-muted small">' +
                Math.round(file.size / 1024) +
                " KB</div>" +
                "</div>" +
                `<span class="badge bg-secondary">#${index + 1}</span>` +
                "</div>" +
                "</div>";
            this.fileListTarget.appendChild(col);
        });
    }

    getImageIdFromResult(result) {
        const rawId = result?.image?.id;
        if (rawId === null || rawId === undefined || rawId === "") {
            return null;
        }

        const imageId = Number(rawId);
        return Number.isSafeInteger(imageId) && imageId > 0
            ? String(imageId)
            : null;
    }

    setUploadedImageIds(imageIds) {
        this.uploadedImageIds = new Set(
            imageIds
                .map(String)
                .filter((imageId) => /^[1-9]\d*$/.test(imageId)),
        );
        this.selectedUploadedImageIds.clear();
        this.bulkTagModeActive = false;
        this.syncBulkTagMode();
        this.updateBulkTagSelection();
    }

    toggleBulkTagMode(event) {
        event.preventDefault();
        if (this.uploadedImageIds.size === 0) {
            return;
        }

        this.bulkTagModeActive = !this.bulkTagModeActive;
        if (!this.bulkTagModeActive) {
            this.clearBulkTagSelection();
            if (this.hasBulkTagConflictContainerTarget) {
                this.bulkTagConflictContainerTarget.replaceChildren();
                this.bulkTagConflictContainerTarget.hidden = true;
            }
        }
        this.syncBulkTagMode();
    }

    syncBulkTagMode() {
        const hasUploadedImages = this.uploadedImageIds.size > 0;
        if (this.hasPostUploadSectionTarget) {
            this.postUploadSectionTarget.hidden = !hasUploadedImages;
        }
        if (this.hasBulkTagPanelTarget) {
            this.bulkTagPanelTarget.hidden = !this.bulkTagModeActive;
        }
        if (this.hasBulkTagModeButtonTarget) {
            this.bulkTagModeButtonTarget.textContent = this.bulkTagModeActive
                ? "Done Tagging"
                : "Tag Multiple";
            this.bulkTagModeButtonTarget.setAttribute(
                "aria-expanded",
                String(this.bulkTagModeActive),
            );
        }

        if (this.hasUploadStatusTarget) {
            this.uploadStatusTarget
                .querySelectorAll(".js-bulk-upload-image-selection")
                .forEach((selection) => {
                    selection.classList.toggle(
                        "d-none",
                        !this.bulkTagModeActive,
                    );
                });
        }
    }

    handleUploadedImageSelection(event) {
        if (
            !this.bulkTagModeActive ||
            !this.hasUploadStatusTarget ||
            !event.target?.matches?.(".js-bulk-upload-image-select")
        ) {
            return;
        }

        const imageId = String(event.target.value ?? "");
        if (!this.uploadedImageIds.has(imageId)) {
            event.target.checked = false;
            return;
        }

        this.selectedUploadedImageIds = new Set(
            Array.from(
                this.uploadStatusTarget.querySelectorAll(
                    ".js-bulk-upload-image-select:checked",
                ),
            )
                .map((checkbox) => String(checkbox.value))
                .filter((selectedId) =>
                    this.uploadedImageIds.has(selectedId),
                ),
        );
        this.updateBulkTagSelection();
    }

    clearBulkTagSelection(event) {
        event?.preventDefault();
        this.selectedUploadedImageIds.clear();
        if (this.hasUploadStatusTarget) {
            this.uploadStatusTarget
                .querySelectorAll(".js-bulk-upload-image-select")
                .forEach((checkbox) => {
                    checkbox.checked = false;
                });
        }
        this.updateBulkTagSelection();
    }

    updateBulkTagSelection() {
        const selectedCount = this.selectedUploadedImageIds.size;
        if (this.hasSelectedImageIdsTarget) {
            this.selectedImageIdsTarget.value = Array.from(
                this.selectedUploadedImageIds,
            ).join(",");
        }
        if (this.hasSelectedCountTarget) {
            this.selectedCountTarget.textContent =
                `${selectedCount} image${selectedCount === 1 ? "" : "s"} selected`;
        }
        if (this.hasClearSelectionButtonTarget) {
            this.clearSelectionButtonTarget.disabled = selectedCount === 0;
        }
        if (this.hasApplyBulkTagsButtonTarget) {
            this.applyBulkTagsButtonTarget.disabled = selectedCount === 0;
        }
    }

    async applyBulkTags(event) {
        event.preventDefault();
        if (this.selectedUploadedImageIds.size === 0) {
            this.showBulkTagStatus(
                "danger",
                "Select at least one uploaded image.",
            );
            return;
        }
        if (this.hasBulkTagFormTarget) {
            await this.submitBulkTags(this.bulkTagFormTarget);
        }
    }

    async applyBulkTagConflicts(event) {
        event.preventDefault();
        const form = event.currentTarget;
        if (form instanceof HTMLFormElement) {
            await this.submitBulkTags(form);
        }
    }

    async submitBulkTags(form) {
        const submitButton = form.querySelector('button[type="submit"]');
        if (submitButton) {
            submitButton.disabled = true;
        }

        try {
            const headers = {
                Accept: "application/json, text/html",
                "X-Requested-With": "XMLHttpRequest",
            };
            if (this.hasCsrfTokenValue && this.csrfTokenValue) {
                headers["X-CSRF-Token"] = this.csrfTokenValue;
            }

            const response = await fetch(form.action, {
                method: "POST",
                body: new FormData(form),
                credentials: "same-origin",
                headers,
            });
            const contentType = (
                response.headers.get("content-type") || ""
            ).toLowerCase();

            if (response.status === 409 && contentType.includes("text/html")) {
                if (!this.hasBulkTagConflictContainerTarget) {
                    throw new Error(
                        "The server returned tag conflicts, but the review form is unavailable.",
                    );
                }
                this.bulkTagConflictContainerTarget.innerHTML =
                    await response.text();
                this.bulkTagConflictContainerTarget.hidden = false;
                this.showBulkTagStatus("", "");

                return;
            }
            if (!contentType.includes("application/json")) {
                throw new Error(
                    `Bulk tag request returned an unexpected response (HTTP ${response.status}).`,
                );
            }

            const payload = await response.json();
            if (!response.ok || !payload?.success) {
                throw new Error(
                    payload?.error ||
                        `Unable to apply tags (HTTP ${response.status}).`,
                );
            }

            if (this.hasBulkTagConflictContainerTarget) {
                this.bulkTagConflictContainerTarget.replaceChildren();
                this.bulkTagConflictContainerTarget.hidden = true;
            }
            this.clearBulkTagSelection();
            this.showBulkTagStatus(
                "success",
                `Tags applied to ${Number(payload.updatedCount) || 0} image(s).`,
            );
        } catch (error) {
            this.showBulkTagStatus(
                "danger",
                error?.message || "Unable to apply tags.",
            );
        } finally {
            if (submitButton?.isConnected) {
                submitButton.disabled = false;
            }
            this.updateBulkTagSelection();
        }
    }

    cancelBulkTagConflicts(event) {
        event.preventDefault();
        if (this.hasBulkTagConflictContainerTarget) {
            this.bulkTagConflictContainerTarget.replaceChildren();
            this.bulkTagConflictContainerTarget.hidden = true;
        }
        this.showBulkTagStatus("", "");
    }

    showBulkTagStatus(type, message) {
        if (!this.hasBulkTagStatusTarget) {
            return;
        }

        this.bulkTagStatusTarget.replaceChildren();
        if (!message) {
            return;
        }

        const alert = document.createElement("div");
        alert.className = `alert alert-${type} mb-0`;
        alert.textContent = message;
        this.bulkTagStatusTarget.appendChild(alert);
    }

    setUploadingState(isUploading) {
        if (this.hasButtonLabelTarget) {
            this.buttonLabelTarget.classList.toggle("d-none", isUploading);
        }
        if (this.hasButtonSpinnerTarget) {
            this.buttonSpinnerTarget.classList.toggle("d-none", !isUploading);
        }

        if (!this.hasUploadButtonTarget) {
            return;
        }

        if (isUploading) {
            this.uploadButtonTarget.setAttribute("disabled", "disabled");
            return;
        }

        this.uploadButtonTarget.toggleAttribute(
            "disabled",
            !this.currentFiles().length,
        );
    }

    showStatus(type, message, detailsHtml = "") {
        if (!this.hasUploadStatusTarget) {
            return;
        }

        const alert = document.createElement("div");
        alert.className = `alert alert-${type}`;
        alert.innerHTML =
            `<div class="fw-semibold mb-1">${this.escapeHtml(message)}</div>` +
            detailsHtml;
        this.uploadStatusTarget.innerHTML = "";
        this.uploadStatusTarget.appendChild(alert);
    }

    buildDetails(results) {
        if (!results.length) {
            return "";
        }

        const items = results
            .map((result) => {
                const ok = Boolean(result && result.success);
                const statusClass = ok ? "text-success" : "text-danger";
                const icon = ok ? "bi-check-circle" : "bi-exclamation-circle";
                const fileName = result?.name
                    ? this.escapeHtml(result.name)
                    : "unnamed";
                const duplicate = result?.existing ? " (duplicate)" : "";
                const error = result?.error
                    ? `: ${this.escapeHtml(result.error)}`
                    : "";

                let applyHtml = "";
                const imageId = ok ? this.getImageIdFromResult(result) : null;
                let selectionHtml = "";
                if (ok && imageId) {
                    const escapedImageId = this.escapeHtml(imageId);
                    const csrfToken = this.escapeHtml(
                        this.hasCsrfTokenValue ? this.csrfTokenValue : "",
                    );
                    const hostId = `tag-modal-host-images-${imageId}`;
                    selectionHtml =
                        `<label class="form-check form-check-inline mb-0 d-none js-bulk-upload-image-selection">` +
                        `<input type="checkbox" class="form-check-input js-bulk-upload-image-select" value="${escapedImageId}" aria-label="Select uploaded image #${escapedImageId}" data-action="change->admin-image-bulk-upload#handleUploadedImageSelection">` +
                        `<span class="visually-hidden">Select image #${escapedImageId}</span></label>`;
                    applyHtml =
                        ` <span class="ms-2 d-inline-block"><div class="tag-modal-trigger d-inline-block" data-controller="tag-modal" data-tag-modal-subject-value="images" data-tag-modal-subject-id-value="${escapedImageId}" data-tag-modal-csrf-token-value="${csrfToken}">` +
                        '<button type="button" class="btn btn-link btn-sm p-0" data-action="click->tag-modal#open">Edit Tags</button>' +
                        `<div id="${hostId}" class="tag-modal-host" data-tag-modal-target="host" aria-hidden="true"></div></div></span>`;
                }

                return `<li class="${statusClass}"><i class="bi ${icon}"></i> ${selectionHtml} ${fileName}${duplicate}${error}${applyHtml}</li>`;
            })
            .join("");

        return `<ul class="mb-0 ps-3">${items}</ul>`;
    }

    async uploadChunk(chunkFiles, chunkIndex) {
        const formData = new FormData(
            this.hasFormTarget ? this.formTarget : this.element,
        );
        formData.delete("uploads[]");
        formData.delete("uploads");

        chunkFiles.forEach((file) => {
            formData.append("uploads[]", file, file.name);
        });

        const response = await fetch(
            this.element.getAttribute("action") || "/admin/images/bulk-upload",
            {
                method: "POST",
                body: formData,
                headers: {
                    "X-Requested-With": "XMLHttpRequest",
                    Accept: "application/json",
                },
            },
        );

        const contentType = (
            response.headers.get("content-type") || ""
        ).toLowerCase();
        if (!contentType.includes("application/json")) {
            const text = await response.text();
            const err = new Error("non-json");
            err.name = "NonJsonResponseError";
            err.status = response.status;
            err.snippet = text.slice(0, 500);
            err.chunkIndex = chunkIndex;
            throw err;
        }

        return response.json();
    }

    escapeHtml(value) {
        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#39;");
    }
}
