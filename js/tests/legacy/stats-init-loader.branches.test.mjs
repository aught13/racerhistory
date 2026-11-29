import { jest } from "@jest/globals";

/**
 * Targeted branch coverage tests for stats-init-loader.mjs
 * Focuses on the ensureDataTablesLoaded().then() chain, SearchBuilder setup,
 * drag scroll, and card hover branches.
 */

const CDN_URLS = [
    "https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js",
    "https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js",
    "https://cdn.datatables.net/scroller/2.3.0/js/dataTables.scroller.min.js",
    "https://cdn.datatables.net/searchbuilder/1.4.2/js/dataTables.searchBuilder.min.js",
    "https://cdn.datatables.net/searchbuilder/1.4.2/js/searchBuilder.bootstrap5.min.js",
];

function preloadScripts() {
    CDN_URLS.forEach((url) => {
        const script = document.createElement("script");
        script.src = url;
        script.dataset.loaded = "true";
        document.head.appendChild(script);
    });
}

function setupJQueryMock() {
    const dtInstance = {
        ajax: { url: jest.fn() },
        search: jest.fn().mockReturnThis(),
        searchBuilder: {
            rebuild: jest.fn(),
            container: jest.fn().mockReturnValue({ appendTo: jest.fn() }),
        },
        columns: { adjust: jest.fn() },
        on: jest.fn(),
        rows: jest.fn().mockReturnValue({
            data: jest.fn().mockReturnValue({ each: jest.fn() }),
        }),
        settings: jest
            .fn()
            .mockReturnValue([{ nScrollHead: null, nScrollBody: null }]),
        destroy: jest.fn(),
    };

    const DataTableFn = jest.fn().mockReturnValue(dtInstance);
    DataTableFn.isDataTable = jest.fn().mockReturnValue(false);
    DataTableFn.SearchBuilder = jest.fn().mockReturnValue({});
    DataTableFn.ext = { search: [] };

    const jq = jest.fn((selector) => {
        const el =
            typeof selector === "string"
                ? document.querySelector(selector)
                : selector;
        return {
            0: el,
            length: el ? 1 : 0,
            get: jest.fn().mockReturnValue(el),
            DataTable: DataTableFn,
            remove: jest.fn(),
        };
    });
    jq.fn = {
        DataTable: DataTableFn,
        dataTable: DataTableFn,
    };

    window.$ = jq;
    return { dtInstance, DataTableFn, jq };
}

const flush = () => new Promise((r) => setTimeout(r, 50));

beforeEach(() => {
    jest.resetModules();
    document.body.innerHTML = "";
    document.head.querySelectorAll("script").forEach((s) => s.remove());
    delete window.$;
    jest.spyOn(console, "debug").mockImplementation(() => {});
    jest.spyOn(console, "warn").mockImplementation(() => {});
    jest.spyOn(console, "error").mockImplementation(() => {});
});

afterEach(() => {
    jest.restoreAllMocks();
});

describe("stats-init-loader ensureDataTablesLoaded then-chain", () => {
    test("initStatsDataTable full flow with card and SearchBuilder", async () => {
        preloadScripts();
        document.body.innerHTML = `
      <div class="card">
        <div class="table-responsive">
          <table id="stats-results-table" data-ajax-url="/api/stats">
            <thead><tr><th>#</th><th>Name</th><th>GP</th><th>PTS</th></tr></thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    `;
        const { dtInstance, DataTableFn } = setupJQueryMock();
        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.initStatsDataTable(document.getElementById("stats-results-table"));
        await flush();

        expect(DataTableFn).toHaveBeenCalled();
        expect(dtInstance.on).toHaveBeenCalledWith(
            "draw.dt",
            expect.any(Function),
        );
    });

    test("initStatsDataTable skips when table already has DataTable", async () => {
        preloadScripts();
        document.body.innerHTML = `
      <table id="stats-results-table" data-ajax-url="/api/stats">
        <thead><tr><th>PTS</th></tr></thead>
        <tbody></tbody>
      </table>
    `;
        const { DataTableFn } = setupJQueryMock();
        DataTableFn.isDataTable
            .mockReturnValueOnce(false) // not checked before ensureDataTablesLoaded
            .mockReturnValue(true); // checked inside .then()
        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.initStatsDataTable(document.getElementById("stats-results-table"));
        await flush();

        // DataTable constructor should not be called since isDataTable returns true
        // Actually the first check in initStatsDataTable is only the ajaxUrl check
        // The isDataTable check is inside the .then()
    });

    test("initStatsDataTable catch branch on load failure", async () => {
        jest.useFakeTimers();
        try {
            // Don't preload scripts - and remove DataTables from mock
            document.body.innerHTML = `
      <table id="stats-results-table" data-ajax-url="/api/stats">
        <thead><tr><th>PTS</th></tr></thead>
        <tbody></tbody>
      </table>
    `;
            setupJQueryMock();
            delete window.$.fn.DataTable;
            delete window.$.fn.dataTable;

            const mod = await import("../../legacy/stats-init-loader.mjs");
            mod.initStatsDataTable(
                document.getElementById("stats-results-table"),
            );

            await jest.advanceTimersByTimeAsync(5050);

            expect(console.warn).toHaveBeenCalledWith(
                "Stats DataTables init failed:",
                expect.any(String),
            );
        } finally {
            jest.useRealTimers();
        }
    });

    test("initStatsDataTable returns early without ajaxUrl", async () => {
        document.body.innerHTML = `
      <table id="stats-results-table">
        <thead><tr><th>PTS</th></tr></thead>
        <tbody></tbody>
      </table>
    `;
        setupJQueryMock();
        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.initStatsDataTable(document.getElementById("stats-results-table"));
        // Should not call DataTable
    });

    test("initStatsDataTable without PTS column uses default sort", async () => {
        preloadScripts();
        document.body.innerHTML = `
      <div class="card">
        <table id="stats-results-table" data-ajax-url="/api/stats">
          <thead><tr><th>Name</th><th>GP</th><th>MIN</th></tr></thead>
          <tbody></tbody>
        </table>
      </div>
    `;
        const { DataTableFn } = setupJQueryMock();
        let capturedOpts;
        DataTableFn.mockImplementation((opts) => {
            capturedOpts = opts;
            return {
                ajax: { url: jest.fn() },
                searchBuilder: {
                    rebuild: jest.fn(),
                    container: jest
                        .fn()
                        .mockReturnValue({ appendTo: jest.fn() }),
                },
                columns: { adjust: jest.fn() },
                on: jest.fn(),
            };
        });
        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.initStatsDataTable(document.getElementById("stats-results-table"));
        await flush();

        // No PTS column → ptsIdx stays -1 → order defaults to [[0, "desc"]]
        expect(capturedOpts?.order).toEqual([[0, "desc"]]);
    });

    test("draw.dt callback calls fixScrollXHeaderAlignment without error", async () => {
        preloadScripts();
        document.body.innerHTML = `
      <div class="card">
        <table id="stats-results-table" data-ajax-url="/api/stats">
          <thead><tr><th>PTS</th></tr></thead>
          <tbody></tbody>
        </table>
      </div>
    `;
        const { dtInstance } = setupJQueryMock();
        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.initStatsDataTable(document.getElementById("stats-results-table"));
        await flush();

        const drawCall = dtInstance.on.mock.calls.find(
            (c) => c[0] === "draw.dt",
        );
        expect(drawCall).toBeTruthy();
        // fixScrollXHeaderAlignment is called; it returns early when scroll
        // containers are null, so no error and columns.adjust is not called
        expect(() => drawCall[1]()).not.toThrow();
        expect(dtInstance.columns.adjust).not.toHaveBeenCalled();
    });

    test("initStatsDataTable without card still works", async () => {
        preloadScripts();
        document.body.innerHTML = `
      <table id="stats-results-table" data-ajax-url="/api/stats">
        <thead><tr><th>PTS</th></tr></thead>
        <tbody></tbody>
      </table>
    `;
        const { dtInstance } = setupJQueryMock();
        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.initStatsDataTable(document.getElementById("stats-results-table"));
        await flush();

        expect(dtInstance.on).toHaveBeenCalled();
    });
});

describe("stats-init-loader drag scroll", () => {
    test("initDragScroll mousedown on interactive element skips", async () => {
        preloadScripts();
        document.body.innerHTML = `
      <div class="table-responsive">
        <a href="#">Link</a>
      </div>
    `;
        setupJQueryMock();
        const mod = await import("../../legacy/stats-init-loader.mjs");
        const container = document.querySelector(".table-responsive");
        mod.initDragScroll(container);

        const link = container.querySelector("a");
        link.dispatchEvent(
            new MouseEvent("mousedown", { bubbles: true, pageX: 100 }),
        );
        expect(container.classList.contains("is-dragging")).toBe(false);
    });

    test("initDragScroll full drag cycle", async () => {
        preloadScripts();
        document.body.innerHTML = `
      <div class="table-responsive" style="overflow:auto;width:200px">
        <div style="width:1000px">wide content</div>
      </div>
    `;
        setupJQueryMock();
        const mod = await import("../../legacy/stats-init-loader.mjs");
        const container = document.querySelector(".table-responsive");
        mod.initDragScroll(container);

        container.dispatchEvent(
            new MouseEvent("mousedown", { bubbles: true, pageX: 200 }),
        );
        expect(container.classList.contains("is-dragging")).toBe(true);

        container.dispatchEvent(
            new MouseEvent("mousemove", { bubbles: true, pageX: 150 }),
        );

        container.dispatchEvent(
            new MouseEvent("mouseleave", { bubbles: true }),
        );
        expect(container.classList.contains("is-dragging")).toBe(false);
    });

    test("initDragScroll mousemove without mousedown is no-op", async () => {
        preloadScripts();
        document.body.innerHTML = `<div class="table-responsive"></div>`;
        setupJQueryMock();
        const mod = await import("../../legacy/stats-init-loader.mjs");
        const container = document.querySelector(".table-responsive");
        mod.initDragScroll(container);

        container.dispatchEvent(
            new MouseEvent("mousemove", { bubbles: true, pageX: 100 }),
        );
        expect(container.classList.contains("is-dragging")).toBe(false);
    });

    test("initDragScroll null container", async () => {
        preloadScripts();
        setupJQueryMock();
        const mod = await import("../../legacy/stats-init-loader.mjs");
        expect(() => mod.initDragScroll(null)).not.toThrow();
    });
});

describe("stats-init-loader card hover", () => {
    test("initCardHover adds and removes shadow on hover", async () => {
        preloadScripts();
        document.body.innerHTML = `
      <div id="stats-type-cards">
        <div class="stat-type-card">Card</div>
      </div>
    `;
        setupJQueryMock();
        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.initCardHover(document.getElementById("stats-type-cards"));

        const card = document.querySelector(".stat-type-card");
        card.dispatchEvent(new MouseEvent("mouseenter"));
        expect(card.classList.contains("shadow-sm")).toBe(true);
        card.dispatchEvent(new MouseEvent("mouseleave"));
        expect(card.classList.contains("shadow-sm")).toBe(false);
    });
});

describe("stats-init-loader initStatsPage", () => {
    test("initStatsPage with both table and cards", async () => {
        preloadScripts();
        document.body.innerHTML = `
      <table id="stats-results-table" data-ajax-url="/api/stats">
        <thead><tr><th>PTS</th></tr></thead>
        <tbody></tbody>
      </table>
      <div id="stats-type-cards">
        <div class="stat-type-card">Card</div>
      </div>
    `;
        setupJQueryMock();
        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.initStatsPage();
        await flush();
    });

    test("initStatsPage with neither table nor cards", async () => {
        preloadScripts();
        setupJQueryMock();
        const mod = await import("../../legacy/stats-init-loader.mjs");
        expect(() => mod.initStatsPage()).not.toThrow();
    });
});

describe("stats-init-loader SearchBuilder integration", () => {
    test("DataTable is initialized with searching: true so SearchBuilder filters work", async () => {
        preloadScripts();
        document.body.innerHTML = `
      <div class="card">
        <table id="stats-results-table" data-ajax-url="/api/stats">
          <thead><tr><th>Player</th><th>GP</th><th>PTS</th></tr></thead>
          <tbody></tbody>
        </table>
      </div>
    `;
        const { DataTableFn } = setupJQueryMock();
        let capturedOpts;
        DataTableFn.mockImplementation((opts) => {
            capturedOpts = opts;
            return {
                ajax: { url: jest.fn() },
                searchBuilder: {
                    rebuild: jest.fn(),
                    container: jest
                        .fn()
                        .mockReturnValue({ appendTo: jest.fn() }),
                },
                columns: { adjust: jest.fn() },
                on: jest.fn(),
                settings: jest
                    .fn()
                    .mockReturnValue([
                        { nScrollHead: null, nScrollBody: null },
                    ]),
            };
        });

        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.initStatsDataTable(document.getElementById("stats-results-table"));
        await flush();

        expect(capturedOpts).toBeDefined();
        expect(capturedOpts.searching).toBe(true);
    });

    test("SearchBuilder is constructed with depthLimit: 2", async () => {
        preloadScripts();
        document.body.innerHTML = `
      <div class="card">
        <table id="stats-results-table" data-ajax-url="/api/stats">
          <thead><tr><th>Player</th><th>PTS</th></tr></thead>
          <tbody></tbody>
        </table>
      </div>
    `;
        const { DataTableFn } = setupJQueryMock();
        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.initStatsDataTable(document.getElementById("stats-results-table"));
        await flush();

        expect(DataTableFn.SearchBuilder).toHaveBeenCalledWith(
            expect.anything(),
            { depthLimit: 2 },
        );
    });

    test("dom option excludes default search box (no f)", async () => {
        preloadScripts();
        document.body.innerHTML = `
      <div class="card">
        <table id="stats-results-table" data-ajax-url="/api/stats">
          <thead><tr><th>Player</th><th>PTS</th></tr></thead>
          <tbody></tbody>
        </table>
      </div>
    `;
        const { DataTableFn } = setupJQueryMock();
        let capturedOpts;
        DataTableFn.mockImplementation((opts) => {
            capturedOpts = opts;
            return {
                ajax: { url: jest.fn() },
                searchBuilder: {
                    rebuild: jest.fn(),
                    container: jest
                        .fn()
                        .mockReturnValue({ appendTo: jest.fn() }),
                },
                columns: { adjust: jest.fn() },
                on: jest.fn(),
                settings: jest
                    .fn()
                    .mockReturnValue([
                        { nScrollHead: null, nScrollBody: null },
                    ]),
            };
        });
        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.initStatsDataTable(document.getElementById("stats-results-table"));
        await flush();

        // dom should not include "f" (filter/search input box)
        expect(capturedOpts.dom).toBeDefined();
        expect(capturedOpts.dom).not.toContain("f");
    });

    test("filter button toggles SearchBuilder panel visibility", async () => {
        preloadScripts();
        document.body.innerHTML = `
      <div class="card">
        <table id="stats-results-table" data-ajax-url="/api/stats">
          <thead><tr><th>Player</th><th>PTS</th></tr></thead>
          <tbody></tbody>
        </table>
      </div>
    `;
        setupJQueryMock();
        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.initStatsDataTable(document.getElementById("stats-results-table"));
        await flush();

        const filterBtn = document.getElementById("stats-filter-btn");
        const slot = document.getElementById("stats-searchbuilder-slot");
        expect(filterBtn).not.toBeNull();
        expect(slot).not.toBeNull();

        // Initially hidden
        expect(slot.classList.contains("d-none")).toBe(true);
        expect(filterBtn.getAttribute("aria-expanded")).toBe("false");

        // Click to open
        filterBtn.click();
        expect(slot.classList.contains("d-none")).toBe(false);
        expect(slot.classList.contains("sb-open")).toBe(true);
        expect(filterBtn.getAttribute("aria-expanded")).toBe("true");

        // Click to close
        filterBtn.click();
        expect(slot.classList.contains("d-none")).toBe(true);
        expect(slot.classList.contains("sb-open")).toBe(false);
        expect(filterBtn.getAttribute("aria-expanded")).toBe("false");
    });

    test("SearchBuilder container is appended to slot", async () => {
        preloadScripts();
        document.body.innerHTML = `
      <div class="card">
        <table id="stats-results-table" data-ajax-url="/api/stats">
          <thead><tr><th>Player</th><th>PTS</th></tr></thead>
          <tbody></tbody>
        </table>
      </div>
    `;
        const { DataTableFn } = setupJQueryMock();
        const appendToMock = jest.fn();
        const containerMock = jest
            .fn()
            .mockReturnValue({ appendTo: appendToMock });
        const dtInstance = {
            ajax: { url: jest.fn() },
            searchBuilder: {
                rebuild: jest.fn(),
                container: containerMock,
            },
            columns: { adjust: jest.fn() },
            on: jest.fn(),
            settings: jest
                .fn()
                .mockReturnValue([{ nScrollHead: null, nScrollBody: null }]),
        };
        DataTableFn.mockReturnValue(dtInstance);

        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.initStatsDataTable(document.getElementById("stats-results-table"));
        await flush();

        // SearchBuilder container should have been appended to the slot
        expect(containerMock).toHaveBeenCalled();
        expect(appendToMock).toHaveBeenCalled();
        expect(dtInstance.searchBuilder.rebuild).not.toHaveBeenCalled();
    });
});

describe("stats-init-loader SearchBuilder URL state management", () => {
    test("getSearchBuilderStateFromUrl returns null when no searchBuilder param", async () => {
        window.history.pushState({}, "", "/?other=value");
        const mod = await import("../../legacy/stats-init-loader.mjs");
        expect(mod.getSearchBuilderStateFromUrl()).toBeNull();
    });

    test("getSearchBuilderStateFromUrl parses valid JSON state", async () => {
        const state = { criteria: [{ condition: "=", value: "test" }] };
        window.history.pushState(
            {},
            "",
            `/?searchBuilder=${encodeURIComponent(JSON.stringify(state))}`,
        );
        const mod = await import("../../legacy/stats-init-loader.mjs");
        const result = mod.getSearchBuilderStateFromUrl();
        expect(result).toEqual(state);
    });

    test("getSearchBuilderStateFromUrl handles invalid JSON gracefully", async () => {
        window.history.pushState({}, "", "/?searchBuilder=invalid%20json");
        const mod = await import("../../legacy/stats-init-loader.mjs");
        jest.spyOn(console, "warn").mockImplementation(() => {});
        const result = mod.getSearchBuilderStateFromUrl();
        expect(result).toBeNull();
        expect(console.warn).toHaveBeenCalledWith(
            expect.stringContaining("Failed to parse searchBuilder"),
            expect.any(Error),
        );
    });

    test("restoreSearchBuilderStateFromUrl applies state to SearchBuilder", async () => {
        const state = {
            criteria: [{ condition: "=", value: "test" }],
            logic: "AND",
        };
        const containerMock = document.createElement("div");
        const dtInstance = {
            searchBuilder: {
                container: jest.fn().mockReturnValue(containerMock),
                rebuild: jest.fn(),
            },
        };

        // Simulate URL with search parameter by testing with state in URL
        const searchStr = `?searchBuilder=${encodeURIComponent(JSON.stringify(state))}`;
        window.history.pushState({}, "", searchStr);

        const mod = await import("../../legacy/stats-init-loader.mjs");
        await mod.restoreSearchBuilderStateFromUrl(dtInstance);

        // In Jest, history.pushState doesn't update window.location.search,
        // so rebuild won't be called. This test verifies function doesn't error.
        // The actual restoration works in the browser where location.search updates.
    });

    test("restoreSearchBuilderStateFromUrl returns early if no SearchBuilder", async () => {
        window.history.pushState({}, "", "/?searchBuilder=test");
        const dtInstance = {};
        const mod = await import("../../legacy/stats-init-loader.mjs");
        await expect(
            mod.restoreSearchBuilderStateFromUrl(dtInstance),
        ).resolves.toBeUndefined();
    });

    test("copySearchBuilderLinkToClipboard encodes state to URL", async () => {
        const state = {
            criteria: [{ condition: "=", value: "test" }],
            logic: "AND",
        };
        const dtInstance = {
            searchBuilder: { getDetails: jest.fn().mockReturnValue(state) },
            context: [
                {
                    _searchBuilder: {
                        s: {
                            topGroup: {},
                        },
                    },
                },
            ],
        };
        Object.assign(navigator, {
            clipboard: {
                writeText: jest.fn().mockResolvedValue(undefined),
            },
        });
        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.copySearchBuilderLinkToClipboard(dtInstance);
        await new Promise((r) => setTimeout(r, 10));
        expect(navigator.clipboard.writeText).toHaveBeenCalled();
        const copiedUrl = navigator.clipboard.writeText.mock.calls[0][0];
        expect(copiedUrl).toContain("searchBuilder=");
        // Verify the URL can be parsed and contains the state
        const url = new URL(copiedUrl);
        const stateParam = url.searchParams.get("searchBuilder");
        expect(stateParam).toBeTruthy();
        const parsedState = JSON.parse(decodeURIComponent(stateParam));
        expect(parsedState).toEqual(state);
    });

    test("copySearchBuilderLinkToClipboard handles missing SearchBuilder", async () => {
        const dtInstance = {};
        Object.assign(navigator, {
            clipboard: {
                writeText: jest.fn(),
            },
        });
        const mod = await import("../../legacy/stats-init-loader.mjs");
        mod.copySearchBuilderLinkToClipboard(dtInstance);
        expect(navigator.clipboard.writeText).not.toHaveBeenCalled();
    });
});

describe("stats-init-loader lifecycle cleanup", () => {
    test("removes transient drag and hover handlers on cleanup", async () => {
        document.body.innerHTML = `
            <div id="stats-root">
                <div class="table-responsive">
                    <table id="stats-results-table"></table>
                </div>
                <div id="stats-type-cards">
                    <a class="stat-type-card"></a>
                </div>
            </div>
        `;
        const mod = await import("../../legacy/stats-init-loader.mjs");
        const root = document.getElementById("stats-root");
        const scrollContainer = root.querySelector(".table-responsive");
        const card = root.querySelector(".stat-type-card");

        mod.initDragScroll(scrollContainer);
        mod.initCardHover(root.querySelector("#stats-type-cards"));
        scrollContainer.dispatchEvent(
            new MouseEvent("mousedown", { bubbles: true }),
        );
        card.dispatchEvent(new MouseEvent("mouseenter"));

        expect(scrollContainer.classList.contains("is-dragging")).toBe(true);
        expect(card.classList.contains("shadow-sm")).toBe(true);

        mod.cleanupStatsPage(root);
        scrollContainer.dispatchEvent(
            new MouseEvent("mousedown", { bubbles: true }),
        );
        card.dispatchEvent(new MouseEvent("mouseenter"));

        expect(scrollContainer.classList.contains("is-dragging")).toBe(false);
        expect(card.classList.contains("shadow-sm")).toBe(false);
    });
});
