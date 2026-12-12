import { Controller } from "@hotwired/stimulus";

const SEARCH_DEBOUNCE_MS = 250;
const RETRY_DELAY_MS = 200;
const MAX_RETRIES = 60;

const PAGE_CONFIGS = {
    "opponents-table": {
        labelPlural: "opponents",
        searchPlaceholder: "Name, short, abbr, or place...",
        serverSide: true,
        order: [[0, "asc"]],
        pageLength: 50,
        lengthMenu: [25, 50, 100, 250],
        scrollY: "60vh",
        scrollCollapse: true,
        scroller: true,
        deferRender: true,
        columns: [
            { data: "name", name: "name" },
            { data: "short", name: "short" },
            { data: "abbr", name: "abbr" },
            { data: "place", name: "place" },
            {
                data: "actions",
                name: "actions",
                orderable: false,
                searchable: false,
            },
        ],
    },
    "places-table": {
        labelPlural: "places",
        searchPlaceholder: "Country, city, or state...",
        serverSide: true,
        order: [[0, "asc"]],
        pageLength: 50,
        lengthMenu: [25, 50, 100, 250],
        scrollY: "60vh",
        scrollCollapse: true,
        scroller: true,
        deferRender: true,
        columns: [
            { data: "country", name: "country" },
            { data: "city", name: "city" },
            { data: "state", name: "state" },
            {
                data: "actions",
                name: "actions",
                orderable: false,
                searchable: false,
            },
        ],
    },
    "sites-table": {
        labelPlural: "sites",
        searchPlaceholder: "Name or place...",
        serverSide: true,
        order: [[0, "asc"]],
        pageLength: 50,
        lengthMenu: [25, 50, 100, 250],
        scrollY: "60vh",
        scrollCollapse: true,
        scroller: true,
        deferRender: true,
        columns: [
            { data: "name", name: "name" },
            { data: "place", name: "place" },
            { data: "capacity", name: "capacity" },
            {
                data: "actions",
                name: "actions",
                orderable: false,
                searchable: false,
            },
        ],
    },
    "game-types-table": {
        labelPlural: "game types",
        searchPlaceholder: "Name or abbreviation...",
        serverSide: false,
        order: [[0, "asc"]],
        pageLength: 25,
        lengthMenu: [25, 50, 100],
        scrollCollapse: true,
        deferRender: true,
    },
    "images-table": {
        imageSelection: true,
        labelPlural: "images",
        searchPlaceholder: "Name, mime, status, id...",
        serverSide: true,
        order: [[1, "desc"]],
        pageLength: 15,
        lengthMenu: [15, 30, 45],
        scrollY: "60vh",
        scrollX: true,
        scrollCollapse: true,
        deferRender: true,
        columns: [
            {
                data: "select",
                name: "select",
                orderable: false,
                searchable: false,
                visible: false,
            },
            { data: "id", name: "id" },
            {
                data: "preview",
                name: "preview",
                orderable: false,
                searchable: false,
            },
            { data: "original_name", name: "original_name" },
            {
                data: "tags",
                name: "tags",
                orderable: false,
                searchable: false,
            },
            { data: "mime", name: "mime" },
            { data: "size", name: "size" },
            { data: "dimensions", name: "dimensions" },
            { data: "status", name: "status" },
            {
                data: "actions",
                name: "actions",
                orderable: false,
                searchable: false,
            },
        ],
    },
    "team-seasons-table": {
        labelPlural: "team seasons",
        searchPlaceholder: "Team, season, semester, league...",
        serverSide: false,
        order: [[1, "desc"]],
        pageLength: 15,
        lengthMenu: [15, 30, 45],
        scrollX: true,
        scrollCollapse: true,
        deferRender: true,
    },
};

export default class extends Controller {
    static targets = [
        "table",
        "searchInput",
        "selectedImageIds",
        "selectedCount",
        "bulkTagButton",
        "tagForm",
        "clearSelectionButton",
        "bulkTagModeButton",
        "bulkTagPanel",
    ];

    connect() {
        this.dtInstance = null;
        this.searchDebounce = null;
        this.initTimer = null;
        this.retryCount = 0;
        this.retryTimer = null;
        this.bulkTagModeActive = false;
        this.selectedImageIds = new Set();
        this.imageBulkRootElement = null;
        this.imageTagFormElement = null;
        this.clearSelectionButtonElement = null;
        this.boundSearchInput = () => this.handleSearchInput();
        this.boundImageSelectionChange = (event) =>
            this.handleImageSelectionChange(event);
        this.boundImageTagChange = () => this.updateImageBulkAction();
        this.boundClearImageSelection = (event) =>
            this.clearImageSelection(event);
        this.boundTagsUpdated = () => this.handleTagsUpdated();

        if (this.hasSearchInputTarget && this.pageConfig) {
            this.searchInputTarget.addEventListener(
                "input",
                this.boundSearchInput,
            );
            this.searchInputTarget.placeholder =
                this.pageConfig.searchPlaceholder;
        }

        if (this.hasImageBulkTargets()) {
            this.imageBulkRootElement = this.element;
            this.imageTagFormElement = this.tagFormTarget;
            this.clearSelectionButtonElement = this.clearSelectionButtonTarget;
            this.imageBulkRootElement.addEventListener(
                "change",
                this.boundImageSelectionChange,
            );
            this.imageTagFormElement.addEventListener(
                "input",
                this.boundImageTagChange,
            );
            this.imageTagFormElement.addEventListener(
                "change",
                this.boundImageTagChange,
            );
            this.imageTagFormElement.addEventListener(
                "click",
                this.boundImageTagChange,
            );
            this.clearSelectionButtonElement.addEventListener(
                "click",
                this.boundClearImageSelection,
            );
            this.updateImageBulkAction();
            this.syncImageBulkTagMode();
        }
        if (this.pageConfig?.imageSelection) {
            this.element.ownerDocument.addEventListener(
                "tags:updated",
                this.boundTagsUpdated,
            );
        }

        this.initTimer = window.setTimeout(() => {
            this.initTimer = null;
            this.retryCount = 0;
            this.initWhenReady();
        }, 0);
    }

    disconnect() {
        if (this.hasSearchInputTarget) {
            this.searchInputTarget.removeEventListener(
                "input",
                this.boundSearchInput,
            );
        }

        this.imageBulkRootElement?.removeEventListener(
            "change",
            this.boundImageSelectionChange,
        );
        this.imageTagFormElement?.removeEventListener(
            "input",
            this.boundImageTagChange,
        );
        this.imageTagFormElement?.removeEventListener(
            "change",
            this.boundImageTagChange,
        );
        this.imageTagFormElement?.removeEventListener(
            "click",
            this.boundImageTagChange,
        );
        this.clearSelectionButtonElement?.removeEventListener(
            "click",
            this.boundClearImageSelection,
        );
        this.element.ownerDocument.removeEventListener(
            "tags:updated",
            this.boundTagsUpdated,
        );
        this.imageBulkRootElement = null;
        this.imageTagFormElement = null;
        this.clearSelectionButtonElement = null;

        if (this.initTimer) {
            window.clearTimeout(this.initTimer);
            this.initTimer = null;
        }

        if (this.searchDebounce) {
            window.clearTimeout(this.searchDebounce);
            this.searchDebounce = null;
        }

        if (this.retryTimer) {
            window.clearTimeout(this.retryTimer);
            this.retryTimer = null;
        }

        this.destroyTable();
    }

    get configuredTableElement() {
        if (!this.hasTableTarget) {
            return null;
        }

        return (
            this.tableTargets.find((table) => PAGE_CONFIGS[table.id]) ??
            this.tableTarget
        );
    }

    get pageConfig() {
        const table = this.configuredTableElement;

        return table ? PAGE_CONFIGS[table.id] || null : null;
    }

    jQueryHandle() {
        return window.jQuery || window.$ || null;
    }

    isDataTablesAvailable() {
        const jq = this.jQueryHandle();
        return Boolean(jq && jq.fn && typeof jq.fn.DataTable === "function");
    }

    hasRequiredExtensions(config) {
        if (!config?.scroller) {
            return true;
        }

        const jq = this.jQueryHandle();
        const namespace = jq?.fn?.dataTable;
        return Boolean(namespace?.Scroller);
    }

    initWhenReady() {
        const config = this.pageConfig;
        if (!this.hasTableTarget || !config) {
            return;
        }

        if (!this.isDataTablesAvailable()) {
            if (this.retryCount >= MAX_RETRIES) {
                return;
            }

            this.retryCount += 1;
            this.retryTimer = window.setTimeout(
                () => this.initWhenReady(),
                RETRY_DELAY_MS,
            );
            return;
        }

        this.initTable();
    }

    destroyTable() {
        if (!this.dtInstance) {
            return;
        }

        try {
            const settings = this.dtInstance.settings?.()[0];
            const request = settings?.jqXHR;
            if (request && request.readyState !== 4) {
                request.abort();
            }
        } catch {
            // no-op: request may already be finalized
        }

        try {
            this.dtInstance.destroy(false);
        } catch {
            // no-op: stale instance during Turbo navigation
        }

        this.dtInstance = null;
    }

    initTable() {
        const jq = this.jQueryHandle();
        const config = this.pageConfig;
        const tableElement = this.configuredTableElement;

        if (
            !jq ||
            typeof jq !== "function" ||
            !tableElement ||
            !config
        ) {
            return;
        }

        const isDataTableFn = jq.fn?.DataTable?.isDataTable;
        if (
            typeof isDataTableFn === "function" &&
            isDataTableFn(tableElement)
        ) {
            this.dtInstance = jq(tableElement).DataTable();
            this.restoreVisibleImageSelection();
            this.syncImageBulkTagMode();
            return;
        }

        const controller = this;
        const supportsServerSide = config.serverSide !== false;
        const options = {
            order: config.order,
            pageLength: config.pageLength ?? 50,
            lengthMenu: config.lengthMenu ?? [25, 50, 100, 250],
            paging: true,
            pagingType: "simple_numbers",
            scrollCollapse: config.scrollCollapse ?? true,
            deferRender: config.deferRender ?? true,
            dom: config.dom ?? "rltip",
            drawCallback: function () {
                const api = this.api();
                const pages = api?.page?.info?.()?.pages;
                const wrapper = jq(api.table().container());
                const pagination = wrapper.find(".dataTables_paginate");

                if (!Number.isFinite(pages) || pages <= 1) {
                    pagination.hide();
                } else {
                    pagination.show();
                }
            },
        };

        if (config.imageSelection) {
            options.rowCallback = function (row) {
                controller.restoreImageSelectionForRow(row);
            };
        }

        if (config.scrollY) {
            options.scrollY = config.scrollY;
        }
        if (config.scrollX) {
            options.scrollX = true;
        }
        if (config.scroller) {
            if (this.hasRequiredExtensions(config)) {
                options.scroller = config.scroller;
            }
        }

        if (supportsServerSide) {
            const dataUrl = tableElement.dataset.datatablesUrl;
            if (!dataUrl) {
                return;
            }

            options.serverSide = true;
            options.processing = true;
            options.ajax = {
                url: dataUrl,
                type: "GET",
            };
            options.columns = config.columns;
            options.language = {
                processing:
                    '<span class="spinner-border spinner-border-sm me-2" role="status"></span>Loading...',
                search: "",
                zeroRecords: `No matching ${config.labelPlural} found.`,
                info: `Showing _START_ to _END_ of _TOTAL_ ${config.labelPlural}`,
                infoEmpty: `No ${config.labelPlural} found.`,
                infoFiltered: `(filtered from _MAX_ total ${config.labelPlural})`,
            };
        }

        this.dtInstance = jq(tableElement).DataTable(options);
        this.restoreVisibleImageSelection();
        this.syncImageBulkTagMode();
    }

    hasImageBulkTargets() {
        return Boolean(
            this.pageConfig?.imageSelection &&
                this.hasSelectedImageIdsTarget &&
                this.hasSelectedCountTarget &&
                this.hasBulkTagButtonTarget &&
                this.hasTagFormTarget &&
                this.hasClearSelectionButtonTarget &&
                this.hasBulkTagModeButtonTarget &&
                this.hasBulkTagPanelTarget,
        );
    }

    toggleImageBulkTagMode(event) {
        event.preventDefault();
        this.bulkTagModeActive = !this.bulkTagModeActive;
        if (!this.bulkTagModeActive) {
            this.selectedImageIds.clear();
            this.restoreVisibleImageSelection();
            this.updateImageBulkAction();
        }
        this.syncImageBulkTagMode();
    }

    syncImageBulkTagMode() {
        if (!this.hasImageBulkTargets()) {
            return;
        }

        this.bulkTagPanelTarget.hidden = !this.bulkTagModeActive;
        this.bulkTagModeButtonTarget.textContent = this.bulkTagModeActive
            ? "Done Tagging"
            : "Tag Multiple";
        this.bulkTagModeButtonTarget.setAttribute(
            "aria-expanded",
            String(this.bulkTagModeActive),
        );

        const selectColumn = this.dtInstance?.column?.(0);
        if (typeof selectColumn?.visible === "function") {
            selectColumn.visible(this.bulkTagModeActive);
        }
    }

    handleImageSelectionChange(event) {
        if (!this.bulkTagModeActive) {
            return;
        }

        if (!event.target?.matches?.(".js-admin-image-select")) {
            return;
        }

        const imageId = String(event.target.value ?? "");
        const numericId = Number(imageId);
        if (!Number.isSafeInteger(numericId) || numericId <= 0) {
            return;
        }

        if (event.target.checked) {
            this.selectedImageIds.add(imageId);
        } else {
            this.selectedImageIds.delete(imageId);
        }
        this.updateImageBulkAction();
    }

    restoreImageSelectionForRow(row) {
        if (!this.hasImageBulkTargets()) {
            return;
        }

        const checkbox = row.querySelector(".js-admin-image-select");
        if (checkbox) {
            checkbox.checked = this.selectedImageIds.has(String(checkbox.value));
        }
    }

    restoreVisibleImageSelection() {
        if (!this.hasImageBulkTargets()) {
            return;
        }

        this.element
            .querySelectorAll(".js-admin-image-select")
            .forEach((checkbox) => {
                checkbox.checked = this.selectedImageIds.has(
                    String(checkbox.value),
                );
            });
    }

    updateImageBulkAction() {
        if (!this.hasImageBulkTargets()) {
            return;
        }

        const selectedIds = Array.from(this.selectedImageIds);
        const hasSelectedTag = this.hasImageTagSelection();
        this.selectedImageIdsTarget.value = selectedIds.join(",");
        this.selectedCountTarget.textContent = `${selectedIds.length} ${
            selectedIds.length === 1 ? "image" : "images"
        } selected`;
        this.clearSelectionButtonTarget.disabled = selectedIds.length === 0;
        this.bulkTagButtonTarget.disabled =
            selectedIds.length === 0 || !hasSelectedTag;
    }

    hasImageTagSelection() {
        return Array.from(
            this.tagFormTarget.querySelectorAll("input, select, textarea"),
        ).some((field) => {
            if (field.type === "checkbox") {
                return field.checked;
            }

            if (field.type === "hidden") {
                const id = Number(field.value);
                return Number.isSafeInteger(id) && id > 0;
            }

            if (field.tagName === "SELECT") {
                return String(field.value ?? "").trim() !== "";
            }

            return (
                field.name === "tags" &&
                String(field.value ?? "").trim() !== ""
            );
        });
    }

    clearImageSelection(event) {
        event.preventDefault();
        this.selectedImageIds.clear();
        this.restoreVisibleImageSelection();
        this.updateImageBulkAction();
    }

    handleTagsUpdated() {
        if (typeof this.dtInstance?.ajax?.reload === "function") {
            this.dtInstance.ajax.reload(null, false);
        }
    }

    handleSearchInput() {
        if (!this.dtInstance || !this.hasSearchInputTarget) {
            return;
        }

        if (this.searchDebounce) {
            window.clearTimeout(this.searchDebounce);
        }

        this.searchDebounce = window.setTimeout(() => {
            if (this.dtInstance) {
                this.dtInstance.search(this.searchInputTarget.value).draw();
            }
        }, SEARCH_DEBOUNCE_MS);
    }
}
