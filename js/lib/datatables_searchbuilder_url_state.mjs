/**
 * DataTables SearchBuilder URL State Extension
 * Automatically adds URL-based state persistence to all SearchBuilder instances
 */

const initializedSearchBuilderInstances = new WeakSet();

/**
 * Get SearchBuilder state from URL parameter
 * @returns {object|null} Parsed state object or null
 */
export function getSearchBuilderStateFromUrl() {
    const params = new URLSearchParams(window.location.search);
    const stateStr = params.get("searchBuilder");
    if (!stateStr) {
        return null;
    }
    try {
        return JSON.parse(decodeURIComponent(stateStr));
    } catch (err) {
        console.warn("Failed to parse searchBuilder URL state:", err);
        return null;
    }
}

/**
 * Update URL with current SearchBuilder state
 * @param {object} dt DataTables instance
 */
function updateUrlWithSearchBuilderState(dt) {
    if (!dt || !dt.searchBuilder) {
        return;
    }

    try {
        const sbInstance =
            dt.context && dt.context[0] && dt.context[0]._searchBuilder;
        if (!sbInstance || !sbInstance.s || !sbInstance.s.topGroup) {
            return;
        }

        const state = dt.searchBuilder.getDetails();
        const url = new URL(window.location);

        if (state && state.criteria && state.criteria.length > 0) {
            url.searchParams.set(
                "searchBuilder",
                encodeURIComponent(JSON.stringify(state)),
            );
        } else {
            url.searchParams.delete("searchBuilder");
        }

        window.history.replaceState({}, "", url);
    } catch (err) {
        console.warn("Failed to update URL with SearchBuilder state:", err);
    }
}

/**
 * Restore SearchBuilder state from URL
 * @param {object} dt DataTables instance
 */
export async function restoreSearchBuilderStateFromUrl(dt) {
    if (!dt || !dt.searchBuilder) {
        return;
    }

    const state = getSearchBuilderStateFromUrl();
    if (!state || !state.criteria || !Array.isArray(state.criteria)) {
        return;
    }

    try {
        const sbInstance =
            dt.context && dt.context[0] && dt.context[0]._searchBuilder;
        if (!sbInstance || !sbInstance.s || !sbInstance.s.topGroup) {
            return;
        }

        dt.searchBuilder.rebuild(state);
        console.log("SearchBuilder state restored from URL:", state);
    } catch (err) {
        console.warn("Failed to restore SearchBuilder state from URL:", err);
    }
}

/**
 * Initialize URL state management for a DataTables instance with SearchBuilder.
 * @param {object} dt DataTables API instance
 */
export function initializeSearchBuilderUrlState(dt) {
    if (!dt || !dt.searchBuilder) {
        return;
    }
    const hasSearchBuilder =
        dt.context && dt.context[0] && dt.context[0]._searchBuilder;
    if (!hasSearchBuilder) {
        return;
    }

    const sbInstance = dt.context[0]._searchBuilder;
    if (!sbInstance.s?.topGroup) {
        dt.one("init.dt", () => initializeSearchBuilderUrlState(dt));
        return;
    }
    if (initializedSearchBuilderInstances.has(sbInstance)) {
        return;
    }
    initializedSearchBuilderInstances.add(sbInstance);

    restoreSearchBuilderStateFromUrl(dt);

    dt.on("draw.dtSearchBuilderUrl", () => {
        updateUrlWithSearchBuilderState(dt);
    });

    if (sbInstance.dom?.container) {
        window
            .$(sbInstance.dom.container)
            .on("click.dtSearchBuilderUrl", "button", () => {
                setTimeout(() => updateUrlWithSearchBuilderState(dt), 100);
            });
    }
}

function initSearchBuilderUrlState(settings) {
    const dt = new window.$.fn.dataTable.Api(settings);
    initializeSearchBuilderUrlState(dt);
}

/**
 * Register the extension with DataTables
 */
export function registerSearchBuilderUrlStateExtension() {
    if (
        typeof window === "undefined" ||
        !window.$ ||
        !window.$.fn ||
        !window.$.fn.dataTable
    ) {
        console.warn(
            "DataTables not available for SearchBuilder URL state extension",
        );
        return;
    }

    // Hook into DataTables initialization using init.dt event (fires after full init)
    window.$(document).on("init.dt", (e, settings) => {
        initSearchBuilderUrlState(settings);
    });

    console.log("SearchBuilder URL state extension registered");
}

/**
 * Copy current SearchBuilder state to clipboard
 * @param {object} dt DataTables instance
 * @returns {Promise<string|null>} URL string or null
 */
export async function copySearchBuilderLinkToClipboard(dt) {
    if (!dt || !dt.searchBuilder) {
        return null;
    }

    try {
        const sbInstance =
            dt.context && dt.context[0] && dt.context[0]._searchBuilder;
        if (!sbInstance || !sbInstance.s || !sbInstance.s.topGroup) {
            console.warn("SearchBuilder not fully initialized");
            return null;
        }

        const state = dt.searchBuilder.getDetails();
        const url = new URL(window.location);
        url.searchParams.set(
            "searchBuilder",
            encodeURIComponent(JSON.stringify(state)),
        );

        if (navigator.clipboard && navigator.clipboard.writeText) {
            await navigator.clipboard.writeText(url.toString());
            console.log("Filter link copied to clipboard");
        }

        return url.toString();
    } catch (err) {
        console.error("Failed to copy SearchBuilder link:", err);
        return null;
    }
}
