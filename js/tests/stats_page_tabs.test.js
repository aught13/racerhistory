/* global afterEach, beforeEach, describe, expect, jest, test */

import { cleanupStatsPage, initStatsPage } from "../lib/stats_page_runtime.js";

const preloadDataTables = () => {
    [
        "https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js",
        "https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js",
        "https://cdn.datatables.net/scroller/2.3.0/js/dataTables.scroller.min.js",
        "https://cdn.datatables.net/searchbuilder/1.4.2/js/dataTables.searchBuilder.min.js",
        "https://cdn.datatables.net/searchbuilder/1.4.2/js/searchBuilder.bootstrap5.min.js",
    ].forEach((src) => {
        const script = document.createElement("script");
        script.src = src;
        script.dataset.loaded = "true";
        document.head.appendChild(script);
    });
};

const mockDataTables = () => {
    const columnVisibility = [];
    const draw = jest.fn();
    const columns = jest.fn();
    columns.adjust = jest.fn(() => ({ draw }));
    const tableApi = {
        column: jest.fn((index) => ({
            visible: (visible, redraw) => {
                columnVisibility[index] = { visible, redraw };
            },
        })),
        columns,
        on: jest.fn(),
        searchBuilder: {
            container: jest.fn(() => ({ appendTo: jest.fn() })),
            rebuild: jest.fn(),
        },
        settings: jest.fn(() => [{ nScrollHead: null, nScrollBody: null }]),
    };
    const dataTable = jest.fn(() => tableApi);
    dataTable.isDataTable = jest.fn(() => false);
    dataTable.SearchBuilder = jest.fn();
    dataTable.ext = { search: [] };
    const jquery = jest.fn(() => ({
        DataTable: dataTable,
        appendTo: jest.fn(),
        remove: jest.fn(),
    }));
    jquery.fn = { DataTable: dataTable, dataTable };
    window.$ = jquery;

    return { columnVisibility, dataTable, tableApi };
};

const flush = () => new Promise((resolve) => setTimeout(resolve, 25));

describe("stats report tabs", () => {
    beforeEach(() => {
        document.body.innerHTML = "";
        document.head
            .querySelectorAll("script")
            .forEach((script) => script.remove());
        delete window.$;
        delete window.DateTime;
        preloadDataTables();
    });

    afterEach(() => {
        const root = document.getElementById("stats-root");
        if (root) {
            cleanupStatsPage(root);
        }
        document.body.innerHTML = "";
        delete window.$;
        delete window.DateTime;
        window.history.pushState({}, "", "/");
    });

    test("initializes the active view and lazily loads the other tab", async () => {
        document.body.innerHTML = `
            <div id="stats-root">
                <ul>
                    <li class="nav-item"><button data-bs-toggle="tab" data-stats-view-tab="totals" data-bs-target="#totals-panel"></button></li>
                    <li class="nav-item"><button data-bs-toggle="tab" data-stats-view-tab="advanced" data-bs-target="#advanced-panel"></button></li>
                </ul>
                <div id="totals-panel" class="tab-pane show active" data-stats-panel="totals">
                    <div class="card"><div class="table-responsive">
                        <table id="stats-results-table" class="stats-results-table" data-ajax-url="/stats?stats_view=totals">
                            <thead><tr><th>Player</th><th data-stats-metric="true">PTS</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div></div>
                </div>
                <div id="advanced-panel" class="tab-pane" data-stats-panel="advanced">
                    <div class="card"><div class="table-responsive">
                        <table id="stats-results-table-advanced" class="stats-results-table" data-ajax-url="/stats?stats_view=advanced">
                            <thead><tr><th>Player</th><th data-stats-metric="true">PPG</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div></div>
                </div>
            </div>
        `;
        const root = document.getElementById("stats-root");
        const { dataTable } = mockDataTables();

        initStatsPage(root);
        await flush();
        expect(dataTable).toHaveBeenCalledTimes(1);
        expect(
            dataTable.mock.calls[0][0].columnDefs.some(
                (definition) => definition.type === "date",
            ),
        ).toBe(false);

        root.querySelector('[data-bs-target="#advanced-panel"]').dispatchEvent(
            new Event("shown.bs.tab", { bubbles: true }),
        );
        await flush();

        expect(dataTable).toHaveBeenCalledTimes(2);
        expect(
            root.querySelector("#stats-results-table-advanced").dataset.ajaxUrl,
        ).toContain("stats_view=advanced");
    });

    test("sets the Date column to the DataTables date type", async () => {
        document.body.innerHTML = `
            <div id="stats-root">
                <div class="card">
                    <table id="stats-results-table" class="stats-results-table" data-ajax-url="/stats/player-game">
                        <thead><tr>
                            <th>Player</th><th>Team</th><th>Opponent</th><th>Date</th><th>PTS</th>
                        </tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        `;
        const root = document.getElementById("stats-root");
        const { dataTable } = mockDataTables();
        const dateTime = function () {};
        dateTime.defaults = {
            minDate: "2001-01-01",
            maxDate: "2026-12-20",
            yearRange: 25,
        };
        window.DateTime = dateTime;

        initStatsPage(root);
        await flush();

        const dateColumn = dataTable.mock.calls[0][0].columnDefs.find(
            (definition) => definition.type === "date",
        );
        expect(dateColumn).toEqual(
            expect.objectContaining({
                type: "date",
                searchBuilderType: "luxon-M/d/yyyy",
                targets: [3],
            }),
        );

        const dateCell =
            '<time class="rh-game-date" datetime="2009-02-28">2/28/2009</time>';
        expect(dateColumn.render(dateCell, "sort")).toBe("2009-02-28");
        expect(dateColumn.render(dateCell, "filter")).toBe("2/28/2009");
        expect(dateColumn.render(dateCell, "display")).toBe(dateCell);
        expect(dateTime.defaults).toEqual({
            minDate: null,
            maxDate: null,
            yearRange: 150,
        });
    });

    test("updates the page URL when changing tabs and preserves filters", () => {
        document.body.innerHTML = `
            <div id="stats-root" data-stats-default-view="totals">
                <ul>
                    <li class="nav-item">
                        <button data-bs-toggle="tab" data-stats-view-tab="totals" data-bs-target="#totals-panel"></button>
                    </li>
                    <li class="nav-item">
                        <button data-bs-toggle="tab" data-stats-view-tab="advanced" data-bs-target="#advanced-panel"></button>
                    </li>
                </ul>
                <div id="totals-panel" data-stats-panel="totals"></div>
                <div id="advanced-panel" data-stats-panel="advanced"></div>
            </div>
        `;
        window.history.pushState(
            {},
            "",
            "/stats/player-career?sport=basketball&team=Women%27s%20Basketball&searchBuilder=state",
        );
        const root = document.getElementById("stats-root");

        initStatsPage(root);
        root.querySelector('[data-stats-view-tab="advanced"]').dispatchEvent(
            new Event("shown.bs.tab", { bubbles: true }),
        );

        const advancedUrl = new URL(window.location.href);
        expect(advancedUrl.searchParams.get("stats_view")).toBe("advanced");
        expect(advancedUrl.searchParams.get("team")).toBe("Women's Basketball");
        expect(advancedUrl.searchParams.get("searchBuilder")).toBe("state");

        root.querySelector('[data-stats-view-tab="totals"]').dispatchEvent(
            new Event("shown.bs.tab", { bubbles: true }),
        );
        expect(
            new URL(window.location.href).searchParams.has("stats_view"),
        ).toBe(false);
    });

    test("hides unavailable advanced columns and its tab", async () => {
        document.body.innerHTML = `
            <div id="stats-root">
                <ul>
                    <li class="nav-item"><button data-bs-toggle="tab" data-stats-view-tab="totals" data-bs-target="#totals-panel"></button></li>
                    <li class="nav-item"><button data-bs-toggle="tab" data-stats-view-tab="advanced" data-bs-target="#advanced-panel"></button></li>
                </ul>
                <div id="totals-panel" class="tab-pane" data-stats-panel="totals"></div>
                <div id="advanced-panel" class="tab-pane show active" data-stats-panel="advanced">
                    <div class="card"><div class="table-responsive">
                        <table id="stats-results-table-advanced" class="stats-results-table" data-ajax-url="/stats?stats_view=advanced" data-stats-view="advanced">
                            <thead><tr>
                                <th>Player</th>
                                <th data-stats-metric="true">GP</th>
                                <th data-stats-metric="true" data-stats-advanced-metric="true">eFG%</th>
                                <th data-stats-metric="true" data-stats-advanced-metric="true">USG%</th>
                            </tr></thead>
                            <tbody></tbody>
                        </table>
                    </div></div>
                </div>
            </div>
        `;
        const root = document.getElementById("stats-root");
        const { columnVisibility, dataTable } = mockDataTables();

        initStatsPage(root);
        await flush();
        const options = dataTable.mock.calls[0][0];
        options.ajax.dataSrc({ data: [["Player", 1, null, null]] });
        await flush();

        expect(columnVisibility[1]).toEqual({ visible: true, redraw: false });
        expect(columnVisibility[2]).toEqual({ visible: false, redraw: false });
        expect(columnVisibility[3]).toEqual({ visible: false, redraw: false });
        expect(
            root.querySelector('[data-bs-target="#advanced-panel"]')
                .parentElement.hidden,
        ).toBe(true);
    });
});
