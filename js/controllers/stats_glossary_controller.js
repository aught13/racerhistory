import { Controller } from "@hotwired/stimulus";
import Popover from "bootstrap/js/dist/popover.js";

export default class extends Controller {
    static targets = ["trigger", "content"];

    connect() {
        this.popover = Popover.getOrCreateInstance(this.triggerTarget, {
            content: this.contentTarget.innerHTML,
            html: true,
            sanitize: true,
            customClass: "rh-stat-glossary-popover",
            placement: "auto",
            trigger: "focus",
            container: "body",
        });
    }

    disconnect() {
        this.popover?.dispose();
        this.popover = null;
    }
}
