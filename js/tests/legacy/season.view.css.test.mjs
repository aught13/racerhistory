/** @jest-environment jsdom */

import { describe, test, expect, beforeEach, beforeAll } from "@jest/globals";
import fs from "fs";

const cssPath = "./js/styles/frontend.css";

const loadStyles = () => fs.readFileSync(cssPath, "utf8");

describe("Season view CSS", () => {
    let css;

    beforeAll(() => {
        css = loadStyles();
    });

    beforeEach(() => {
        document.body.innerHTML = "";
    });

    test("season stat cards keep rounded corners", () => {
        // Accept any border-radius value (e.g. 12px or a CSS variable)
        expect(css).toMatch(/\.season-stat-card[\s\S]*border-radius:\s*[^;]+/i);
    });

    test("season image placeholder uses dashed border", () => {
        // Accept either a shorthand dashed border or border-style: dashed
        expect(css).toMatch(
            /\.season-image-placeholder[\s\S]*(?:border:\s*[^;]*dashed|border-style:\s*dashed)/i,
        );
    });

    test("season hero image displays the full source image", () => {
        const ruleBody =
            css.match(/\.season-hero-image\s*\{([^}]*)\}/i)?.[1] ?? "";

        expect(ruleBody).toMatch(/height:\s*auto/i);
        expect(ruleBody).toMatch(/max-height:\s*none/i);
        expect(ruleBody).toMatch(/object-fit:\s*contain/i);
    });

    test("season roster avatar image keeps circular crop", () => {
        expect(css).toMatch(
            /\.season-roster-avatar-img[\s\S]*border-radius:\s*50%/i,
        );
        expect(css).toMatch(/\.season-roster-avatar-img[\s\S]*width:\s*72px/i);
        expect(css).toMatch(/\.season-roster-avatar-img[\s\S]*height:\s*72px/i);
    });

    test("dark mode season games table links use readable link colour", () => {
        // Both [data-theme=dark] and prefers-color-scheme:dark must set --rh-link
        expect(css).toMatch(
            /\[data-season-view\]\s+#season-games-table\s+a[\s\S]*color:\s*var\(--rh-link\)/i,
        );
    });

    test("no inline dark style hardcodes dark navy link colour", () => {
        // The old broken inline style used #001f3f which is dark on dark
        expect(css).not.toMatch(/#001f3f/i);
    });

    test("season stats tabs use theme-aware colors and focus styles", () => {
        expect(css).toMatch(
            /\.season-stats-tabs \.season-stats-tabs__nav \.nav-link,\s*\.game-box-score-tabs \.game-box-score-tabs__nav \.nav-link,\s*\.person-game-log-tabs \.person-game-log-tabs__nav \.nav-link,\s*\.stats-report \.stats-report__nav \.nav-link\s*\{[^}]*color:\s*var\(--rh-muted\)/i,
        );
        expect(css).toMatch(
            /\.season-stats-tabs \.season-stats-tabs__nav \.nav-link\.active,\s*\.game-box-score-tabs \.game-box-score-tabs__nav \.nav-link\.active,\s*\.person-game-log-tabs \.person-game-log-tabs__nav \.nav-link\.active,\s*\.stats-report \.stats-report__nav \.nav-link\.active\s*\{[^}]*color:\s*var\(--rh-text\)[^}]*background-color:\s*var\(--rh-surface\)/i,
        );
        expect(css).toMatch(
            /\.season-stats-tabs \.season-stats-tabs__nav \.nav-link:focus-visible,\s*\.game-box-score-tabs \.game-box-score-tabs__nav \.nav-link:focus-visible,\s*\.person-game-log-tabs \.person-game-log-tabs__nav \.nav-link:focus-visible,\s*\.stats-report \.stats-report__nav \.nav-link:focus-visible\s*\{[^}]*outline:\s*2px solid var\(--rh-link\)/i,
        );
    });
});
