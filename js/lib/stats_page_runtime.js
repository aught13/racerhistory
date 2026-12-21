/**
 * Stats page initialization loader.
 *
 * Enhances stats pages with DataTables AJAX loading, SearchBuilder filtering,
 * Scroller for virtual infinite scroll, numeric column sorting, and
 * drag-to-scroll on wide tables. Initializes on DOMContentLoaded and turbo:load.
 */

import {
    copySearchBuilderLinkToClipboard,
    getSearchBuilderStateFromUrl,
    initializeSearchBuilderUrlState,
    restoreSearchBuilderStateFromUrl,
} from "../lib/datatables_searchbuilder_url_state.mjs";

/** Stat column header labels that contain numeric data. */
const NUMERIC_COLUMNS = [
    "GP",
    "GS",
    "MIN",
    "FGM",
    "FGA",
    "3PM",
    "3PA",
    "FTM",
    "FTA",
    "ORB",
    "DRB",
    "RB",
    "AST",
    "STL",
    "BS",
    "TRN",
    "PF",
    "PTS",
    "PPG",
    "2PM",
    "2PA",
    "FG%",
    "2P%",
    "3P%",
    "FT%",
    "FT/FGA",
    "TS%",
    "eFG%",
    "3PAr",
    "FTr",
    "ORB%",
    "DRB%",
    "TRB%",
    "AST%",
    "STL%",
    "BLK%",
    "TOV%",
    "USG%",
    "PProd",
    "Seasons",
    "#",
];

/** Number of rows visible at a time (Scroller display buffer). */
const SCROLLER_THRESHOLD = 75;
const dragScrollListeners = new WeakMap();
const cardHoverListeners = new WeakMap();
const statsTableInstances = new WeakMap();
const statsTableInitPromises = new WeakMap();
const statsTabListeners = new WeakMap();

function resolveRoot(root) {
    return typeof root?.querySelector === "function" ? root : document;
}

/* ——— Helpers ————————————————————————————————————————— */

function hasJquery() {
    return typeof window.$ === "function" && typeof window.$.fn === "object";
}

function hasDataTables() {
    return (
        typeof window.$?.fn?.DataTable === "function" ||
        typeof window.$?.fn?.dataTable === "function"
    );
}

function hasSearchBuilder() {
    return typeof window.$?.fn?.dataTable?.SearchBuilder === "function";
}

function waitForCondition(checkFn, timeoutMs, intervalMs) {
    if (checkFn()) {
        return Promise.resolve();
    }
    return new Promise((resolve, reject) => {
        const start = Date.now();
        const tick = () => {
            if (checkFn()) {
                resolve();
                return;
            }
            if (Date.now() - start >= timeoutMs) {
                reject(new Error("Condition timed out"));
                return;
            }
            setTimeout(tick, intervalMs);
        };
        setTimeout(tick, intervalMs);
    });
}

/**
 * Ensure jQuery + DataTables core + Bootstrap 5 + Scroller + SearchBuilder
 * JS are loaded and ready.
 *
 * @returns {Promise<void>}
 */
async function ensureDataTablesLoaded() {
    if (!hasJquery()) {
        await waitForCondition(hasJquery, 10000, 50); // Increased from 5000ms to 10000ms
    }
    if (!hasDataTables()) {
        await waitForCondition(hasDataTables, 5000, 50); // Increased from 3000ms to 5000ms
    }
    await waitForCondition(hasSearchBuilder, 5000, 50); // Increased from 3000ms to 5000ms
}

/**
 * Copy current SearchBuilder state to clipboard as a shareable URL.
 * Now delegates to the centralized extension.
 *
 * @param {object} dt DataTables instance
 */
async function copySearchBuilderLinkToClipboardLocal(dt) {
    return copySearchBuilderLinkToClipboard(dt);
}

/* ——— Public functions ———————————————————————————————— */

/**
 * Main entry point. Called on page load.
 */
function initStatsPage(root = document) {
    root = resolveRoot(root);
    const tables = Array.from(
        root.querySelectorAll(
            ".stats-results-table[data-ajax-url], #stats-results-table[data-ajax-url]",
        ),
    );
    const cards = root.querySelector("#stats-type-cards");

    const activeTable =
        tables.find((table) => isStatsTablePanelActive(table)) || tables[0];
    if (activeTable) {
        initStatsDataTable(activeTable, root);
    }

    const tabs = root.querySelectorAll(
        "[data-bs-toggle='tab'][data-stats-view-tab]",
    );
    if (tabs.length > 1 && !statsTabListeners.has(root)) {
        const handleTabShown = (event) => {
            const tab = event.target?.closest?.("[data-bs-toggle='tab']");
            const targetSelector = tab?.getAttribute("data-bs-target");
            if (!targetSelector) {
                return;
            }
            const panel = root.querySelector(targetSelector);
            const viewId =
                tab.dataset.statsViewTab || panel?.dataset.statsPanel;
            if (viewId) {
                updateStatsViewUrl(viewId, root.dataset.statsDefaultView);
            }
            const table = panel?.querySelector(
                ".stats-results-table[data-ajax-url], #stats-results-table[data-ajax-url]",
            );
            if (table) {
                initStatsDataTable(table, root);
            }
        };
        root.addEventListener("shown.bs.tab", handleTabShown);
        statsTabListeners.set(root, handleTabShown);
    }

    if (cards) {
        initCardHover(cards);
    }
}

function updateStatsViewUrl(viewId, defaultView) {
    const url = new URL(window.location.href);
    if (viewId === defaultView) {
        url.searchParams.delete("stats_view");
    } else {
        url.searchParams.set("stats_view", viewId);
    }

    window.history.replaceState(window.history.state, "", url);
}

function isStatsTablePanelActive(table) {
    const panel = table.closest("[data-stats-panel]");
    return (
        !panel ||
        (panel.classList.contains("active") && panel.classList.contains("show"))
    );
}

/**
 * Initialize DataTables on a stats results table with AJAX data source.
 *
 * - Loads all data via AJAX from the data-ajax-url attribute
 * - Numeric type detection for stat columns (fixes text-based sorting)
 * - SearchBuilder for advanced client-side filtering on the full dataset
 * - Scroller with deferRender for virtual infinite scroll
 * - scrollX for horizontal scroll on wide tables
 *
 * @param {HTMLTableElement} table
 */
function initStatsDataTable(table, root = table.ownerDocument) {
    const ajaxUrl = table.dataset.ajaxUrl;
    if (!ajaxUrl) {
        return Promise.resolve(null);
    }
    const existing = statsTableInstances.get(table);
    if (existing) {
        existing.columns.adjust().draw(false);
        return Promise.resolve(existing);
    }
    const pending = statsTableInitPromises.get(table);
    if (pending) {
        return pending;
    }

    /* Detect numeric column indices from header text */
    const headers = table.querySelectorAll("thead th");
    const numericTargets = [];
    const dateTargets = [];
    headers.forEach((th, idx) => {
        const label = th.textContent.trim();
        if (NUMERIC_COLUMNS.includes(label)) {
            numericTargets.push(idx);
        }
        if (label === "Date") {
            dateTargets.push(idx);
        }
    });

    /* Find PTS column index for default sort */
    let ptsIdx = -1;
    headers.forEach((th, idx) => {
        if (th.textContent.trim() === "PTS") {
            ptsIdx = idx;
        }
    });

    let dt = null;
    const dtOptions = {
        ajax: {
            url: ajaxUrl,
            dataSrc: (response) => {
                setTimeout(() => {
                    if (dt && response && Array.isArray(response.data)) {
                        applyAvailableStatsColumns(
                            dt,
                            table,
                            response.data,
                            root,
                        );
                    }
                }, 0);

                return Array.isArray(response?.data) ? response.data : [];
            },
        },
        deferRender: true,
        searching: true,
        ordering: true,
        info: true,
        autoWidth: true,
        scrollX: true,
        scrollY: "65vh",
        scroller: true,
        dom: "rti",
        pageLength: SCROLLER_THRESHOLD,
        order: ptsIdx >= 0 ? [[ptsIdx, "desc"]] : [[0, "desc"]],
        columnDefs: [
            { type: "num", targets: numericTargets },
            ...(dateTargets.length > 0
                ? [
                      {
                          type: "date",
                          searchBuilderType: "luxon-M/d/yyyy",
                          targets: dateTargets,
                          render(data, type) {
                              const value = String(data ?? "");
                              const display = value
                                  .replace(/<[^>]*>/g, "")
                                  .trim();
                              if (type === "sort" || type === "type") {
                                  const datetime =
                                      value.match(/datetime="([^"]+)"/i);
                                  return datetime?.[1] ?? data;
                              }
                              if (type === "filter") {
                                  return display;
                              }

                              return data;
                          },
                      },
                  ]
                : []),
            { orderSequence: ["desc", "asc"], targets: "_all" },
        ],
        language: {
            info: "Showing _START_ to _END_ of _TOTAL_ rows",
            infoEmpty: "No rows available",
            infoFiltered: "(filtered from _MAX_ total rows)",
            loadingRecords: "Loading stats\u2026",
            processing: "Processing\u2026",
            zeroRecords: "No matching stats found",
        },
    };

    const initPromise = ensureDataTablesLoaded()
        .then(() => {
            if (!table.isConnected) {
                return null;
            }
            if (
                window.$.fn.dataTable &&
                window.$.fn.dataTable.isDataTable(table)
            ) {
                dt = window.$(table).DataTable();
                statsTableInstances.set(table, dt);
                return dt;
            }
            dt = window.$(table).DataTable(dtOptions);
            statsTableInstances.set(table, dt);
            setupStatsSearchBuilderUi(dt, table, root);
            /* Fix header/body alignment after each draw (scrollX + Bootstrap sort-icon padding mismatch) */
            dt.on("draw.dt", function () {
                fixScrollXHeaderAlignment(dt);
            });
            initDragScroll(table.closest(".table-responsive"));
            return dt;
        })
        .catch((err) => {
            console.warn("Stats DataTables init failed:", err.message);
            return null;
        });
    statsTableInitPromises.set(table, initPromise);

    return initPromise;
}

function applyAvailableStatsColumns(dt, table, rows, root) {
    const headers = Array.from(table.querySelectorAll("thead th"));
    let hasAdvancedMetric = false;
    headers.forEach((header, index) => {
        if (header.dataset.statsMetric !== "true") {
            return;
        }
        const hasValue = rows.some((row) => {
            const value = row?.[index];
            return (
                value !== null &&
                value !== "" &&
                value !== undefined &&
                value !== "-" &&
                Number.isFinite(Number(value))
            );
        });
        dt.column(index).visible(hasValue, false);
        if (header.dataset.statsAdvancedMetric === "true" && hasValue) {
            hasAdvancedMetric = true;
        }
    });

    if (table.dataset.statsView === "advanced" && !hasAdvancedMetric) {
        const panel = table.closest("[data-stats-panel]");
        const tab = panel
            ? root.querySelector(`[data-bs-target="#${panel.id}"]`)
            : null;
        if (tab) {
            tab.closest(".nav-item")?.setAttribute("hidden", "hidden");
            if (panel.classList.contains("active")) {
                const fallbackTab = Array.from(
                    root.querySelectorAll("[data-bs-toggle='tab']"),
                ).find((candidate) => !candidate.closest(".nav-item")?.hidden);
                fallbackTab?.click();
            }
        }
    }

    dt.columns.adjust().draw(false);
}

const STATS_DATE_PICKER_YEAR_RANGE = 150;

function setupStatsSearchBuilderUi(dt, table, root = table.ownerDocument) {
    const card = table.closest(".card");
    if (!card || !card.parentNode) {
        return;
    }

    const suffix = table.id === "stats-results-table" ? "" : `-${table.id}`;
    const controlsId = `stats-controls${suffix}`;
    let controls = root.querySelector(`#${controlsId}`);
    if (!controls) {
        controls = document.createElement("div");
        controls.id = controlsId;
        controls.className =
            "d-flex align-items-center justify-content-end gap-2 mb-2";
        card.parentNode.insertBefore(controls, card);
    }

    let copyBtn = root.querySelector(`#stats-copy-link-btn${suffix}`);
    if (!copyBtn) {
        copyBtn = document.createElement("button");
        copyBtn.type = "button";
        copyBtn.id = `stats-copy-link-btn${suffix}`;
        copyBtn.className = "btn btn-sm btn-outline-secondary";
        copyBtn.title = "Copy current filters as shareable link";
        copyBtn.innerHTML =
            '<span><i class="bi bi-link-45deg"></i> Copy Link</span>';
        copyBtn.addEventListener("click", () => {
            copySearchBuilderLinkToClipboardLocal(dt);
        });
        controls.appendChild(copyBtn);
    }

    let filterBtn = root.querySelector(`#stats-filter-btn${suffix}`);
    if (!filterBtn) {
        filterBtn = document.createElement("button");
        filterBtn.type = "button";
        filterBtn.id = `stats-filter-btn${suffix}`;
        filterBtn.className = "btn btn-sm btn-outline-secondary";
        filterBtn.innerHTML =
            '<span><i class="bi bi-funnel"></i> Filter</span>';
        filterBtn.setAttribute("aria-expanded", "false");
        controls.appendChild(filterBtn);
    }

    let slot = root.querySelector(`#stats-searchbuilder-slot${suffix}`);
    if (!slot) {
        slot = document.createElement("div");
        slot.id = `stats-searchbuilder-slot${suffix}`;
        slot.className = "searchbuilder-panel stats-searchbuilder-slot d-none";
        card.parentNode.insertBefore(slot, card);
    } else {
        slot.classList.add("searchbuilder-panel", "d-none");
        slot.classList.remove("sb-open");
        slot.innerHTML = "";
    }

    if (!filterBtn.dataset.sbToggleBound) {
        filterBtn.addEventListener("click", () => {
            const willOpen = slot.classList.contains("d-none");
            slot.classList.toggle("d-none", !willOpen);
            slot.classList.toggle("sb-open", willOpen);
            filterBtn.setAttribute(
                "aria-expanded",
                willOpen ? "true" : "false",
            );
        });
        filterBtn.dataset.sbToggleBound = "true";
    }

    const hasDateColumn = Array.from(table.querySelectorAll("thead th")).some(
        (header) => header.textContent.trim() === "Date",
    );
    if (hasDateColumn && typeof window.DateTime === "function") {
        window.DateTime.defaults.minDate = null;
        window.DateTime.defaults.maxDate = null;
        window.DateTime.defaults.yearRange = STATS_DATE_PICKER_YEAR_RANGE;
    }

    new window.$.fn.dataTable.SearchBuilder(dt, { depthLimit: 2 });
    dt.searchBuilder.container().appendTo(window.$(slot));
    initializeSearchBuilderUrlState(dt);
}

/**
 * Fix header/body column alignment for DataTables scrollX.
 *
 * With scrollX + Bootstrap 5, header <th> cells receive 20px right-padding
 * for sort indicators while body <td> cells use only 8px. Both tables use
 * table-layout:auto, so the browser independently distributes the same total
 * width, misaligning columns. This function reads the body's rendered column
 * widths and applies them to the header using table-layout:fixed and
 * box-sizing:border-box so the browser honours the values exactly.
 *
 * @param {object} dt - DataTables API instance
 */
function fixScrollXHeaderAlignment(dt) {
    const settings = dt.settings()[0];
    if (!settings) {
        return;
    }
    const scrollHead = settings.nScrollHead;
    const scrollBody = settings.nScrollBody;
    if (!scrollHead || !scrollBody) {
        return;
    }
    const headTable = scrollHead.querySelector(
        ".dataTables_scrollHeadInner table",
    );
    const bodyFirstRow = scrollBody.querySelector("tbody tr:first-child");
    const headThs = headTable
        ? Array.from(headTable.querySelectorAll("thead th"))
        : [];
    if (!headTable || !bodyFirstRow || headThs.length === 0) {
        return;
    }
    const bodyTds = Array.from(bodyFirstRow.querySelectorAll("td"));
    if (bodyTds.length !== headThs.length) {
        return;
    }

    /* Read body column rendered widths (border-box, auto-layout result) */
    let totalWidth = 0;
    const colWidths = bodyTds.map((td) => {
        const w = td.getBoundingClientRect().width;
        totalWidth += w;
        return w;
    });

    /* Apply body widths to header -- border-box treats each width as the
       full cell size, matching the body cell border-box */
    headThs.forEach((th, i) => {
        th.style.boxSizing = "border-box";
        th.style.width = colWidths[i] + "px";
        th.style.minWidth = colWidths[i] + "px";
    });

    /* Force fixed layout so the browser respects our explicit widths */
    headTable.style.width = totalWidth + "px";
    headTable.style.tableLayout = "fixed";
}

/**
 * Enable click-and-drag horizontal scrolling on a container.
 *
 * @param {HTMLElement|null} container
 */
function initDragScroll(container) {
    if (!container || dragScrollListeners.has(container)) {
        return;
    }
    let isDown = false;
    let startX = 0;
    let scrollLeft = 0;

    const listeners = {
        mousedown: (e) => {
            if (e.target.closest("a, button, input, select, textarea")) {
                return;
            }
            isDown = true;
            container.classList.add("is-dragging");
            startX = e.pageX - container.offsetLeft;
            scrollLeft = container.scrollLeft;
        },
        mouseleave: () => {
            isDown = false;
            container.classList.remove("is-dragging");
        },
        mouseup: () => {
            isDown = false;
            container.classList.remove("is-dragging");
        },
        mousemove: (e) => {
            if (!isDown) {
                return;
            }
            e.preventDefault();
            const x = e.pageX - container.offsetLeft;
            container.scrollLeft = scrollLeft - (x - startX);
        },
    };

    Object.entries(listeners).forEach(([eventName, handler]) => {
        container.addEventListener(eventName, handler);
    });
    dragScrollListeners.set(container, listeners);
}

function cleanupDragScroll(container) {
    const listeners = dragScrollListeners.get(container);
    if (!listeners) {
        return;
    }

    Object.entries(listeners).forEach(([eventName, handler]) => {
        container.removeEventListener(eventName, handler);
    });
    container.classList.remove("is-dragging");
    dragScrollListeners.delete(container);
}

/**
 * Add hover effects to stat type cards on the index page.
 *
 * @param {HTMLElement} container
 */
function initCardHover(container) {
    const cards = container.querySelectorAll(".stat-type-card");
    cards.forEach((card) => {
        if (cardHoverListeners.has(card)) {
            return;
        }

        const listeners = {
            mouseenter: () => {
                card.classList.add("shadow-sm");
            },
            mouseleave: () => {
                card.classList.remove("shadow-sm");
            },
        };

        Object.entries(listeners).forEach(([eventName, handler]) => {
            card.addEventListener(eventName, handler);
        });
        cardHoverListeners.set(card, listeners);
    });
}

function cleanupCardHover(container) {
    if (!container) {
        return;
    }

    container.querySelectorAll(".stat-type-card").forEach((card) => {
        const listeners = cardHoverListeners.get(card);
        if (!listeners) {
            return;
        }

        Object.entries(listeners).forEach(([eventName, handler]) => {
            card.removeEventListener(eventName, handler);
        });
        card.classList.remove("shadow-sm");
        cardHoverListeners.delete(card);
    });
}

// Export for testing
export {
    initStatsPage,
    initStatsDataTable,
    fixScrollXHeaderAlignment,
    initDragScroll,
    initCardHover,
    cleanupStatsPage,
    getSearchBuilderStateFromUrl,
    restoreSearchBuilderStateFromUrl,
    copySearchBuilderLinkToClipboardLocal as copySearchBuilderLinkToClipboard,
    NUMERIC_COLUMNS,
    SCROLLER_THRESHOLD,
};

function cleanupStatsPage(root = document) {
    root = resolveRoot(root);
    const tables = Array.from(
        root.querySelectorAll(".stats-results-table, #stats-results-table"),
    );
    tables.forEach((table) => {
        cleanupDragScroll(table.closest(".table-responsive"));
        if (hasJquery() && window.$.fn?.dataTable) {
            try {
                if (window.$.fn.dataTable.isDataTable(table)) {
                    window.$(table).DataTable().destroy(false);
                }
            } catch (err) {
                console.warn("Failed to clean up stats DataTable", err);
            }
        }
        statsTableInstances.delete(table);
        statsTableInitPromises.delete(table);
    });

    cleanupCardHover(root.querySelector("#stats-type-cards"));

    root.querySelectorAll(
        '[id^="stats-searchbuilder-slot"], [id^="stats-controls"]',
    ).forEach((element) => element.remove());
    const tabListener = statsTabListeners.get(root);
    if (tabListener) {
        root.removeEventListener("shown.bs.tab", tabListener);
        statsTabListeners.delete(root);
    }
}
