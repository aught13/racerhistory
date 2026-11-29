/* global afterEach, beforeEach, describe, expect, jest, test */

import { Application } from "@hotwired/stimulus";

jest.mock("bootstrap/js/dist/popover.js", () => ({
    __esModule: true,
    default: {
        getOrCreateInstance: jest.fn(),
    },
}));

import Popover from "bootstrap/js/dist/popover.js";
import StatsGlossaryController from "../controllers/stats_glossary_controller.js";

describe("stats glossary controller", () => {
    let application;
    let dispose;

    beforeEach(() => {
        document.body.innerHTML = `
            <div data-controller="stats-glossary">
                <button data-stats-glossary-target="trigger">Stat glossary</button>
                <div data-stats-glossary-target="content">
                    <p><strong>TS%</strong> = <code>PTS / (2 * FGA)</code></p>
                </div>
            </div>
        `;
        dispose = jest.fn();
        Popover.getOrCreateInstance.mockReturnValue({ dispose });
        application = Application.start();
        application.register("stats-glossary", StatsGlossaryController);
    });

    afterEach(() => {
        application?.stop();
        application = null;
        document.body.innerHTML = "";
        jest.clearAllMocks();
    });

    test("opens a sanitized Bootstrap popover with the glossary and disposes it on disconnect", async () => {
        await new Promise((resolve) => setTimeout(resolve, 0));

        const trigger = document.querySelector(
            '[data-stats-glossary-target="trigger"]',
        );
        expect(Popover.getOrCreateInstance).toHaveBeenCalledWith(
            trigger,
            expect.objectContaining({
                content: expect.stringContaining("TS%"),
                html: true,
                sanitize: true,
                customClass: "rh-stat-glossary-popover",
                placement: "auto",
                trigger: "focus",
                container: "body",
            }),
        );

        document.querySelector('[data-controller="stats-glossary"]').remove();
        await new Promise((resolve) => setTimeout(resolve, 0));
        expect(dispose).toHaveBeenCalledTimes(1);
    });
});
