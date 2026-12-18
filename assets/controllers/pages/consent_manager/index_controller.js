import { Controller } from '@hotwired/stimulus';

// The same checks as ConsentAppearance::theme(); saving enforces them.
const readable = [['text', 'background', 'Text'], ['accent', 'background', 'Links and focus outline'], ['button_text', 'button_background', 'Button text']];

function luminance(hex) {
    const channel = (offset) => {
        const value = parseInt(hex.slice(offset, offset + 2), 16) / 255;
        return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    };
    return 0.2126 * channel(1) + 0.7152 * channel(3) + 0.0722 * channel(5);
}

export function contrastRatio(first, second) {
    const [lighter, darker] = [luminance(first), luminance(second)].sort((a, b) => b - a);
    return (lighter + 0.05) / (darker + 0.05);
}

/** Live preview of the built-in banner. Nothing here is saved; the form is. */
export default class extends Controller {
    static targets = ['banner', 'close', 'title', 'description', 'details', 'privacy', 'categories', 'legend', 'buttons', 'reopen', 'contrast', 'colorValue', 'nameInput', 'barNote', 'requestLink', 'requestPreview', 'requestBanner', 'trackerLink', 'trackerPreview', 'trackerBanner', 'doNotSellLink', 'doNotSellPreview', 'doNotSellBanner'];

    connect() {
        this.update();
    }

    field(name) {
        return this.element.querySelector(`[name="${name}"]`);
    }

    // An empty field shows its default, as the banner will.
    text(name) {
        const input = this.field(name);
        if (!input) return '';
        return input.value.trim() || input.dataset.default || '';
    }

    update() {
        const document = this.element.ownerDocument;
        const name = this.hasNameInputTarget ? this.nameInputTarget.value.trim() : '';
        this.titleTarget.textContent = this.text('text[title]').split('{name}').join(name);
        if (this.hasCloseTarget) {
            // The preview shows the banner without regions, which is EU-style.
            const label = this.text('text[dismiss_reject]');
            this.closeTarget.setAttribute('aria-label', label);
            this.closeTarget.title = label;
        }
        this.descriptionTarget.textContent = this.text('text[description]');
        const paragraphs = Array.from(this.element.querySelectorAll('[name="text[details][]"]'), (input) => input.value.trim()).filter(Boolean);
        this.detailsTarget.replaceChildren(...paragraphs.map((paragraph) => {
            const node = document.createElement('p');
            node.textContent = paragraph;
            return node;
        }));

        const url = (this.field('privacy_policy_url')?.value || '').trim();
        const privacyLink = this.privacyTarget.querySelector('a');
        privacyLink.hidden = !url.startsWith('https://');
        privacyLink.textContent = this.text('text[privacy_link]');
        const requests = this.element.querySelector('#consent-requests-enabled')?.checked === true;
        if (this.hasRequestLinkTarget) {
            this.requestLinkTarget.hidden = !requests;
            this.requestLinkTarget.textContent = this.text('text[request_link]');
        }
        const trackers = this.element.querySelector('#consent-tracker-list-enabled')?.checked === true;
        if (this.hasTrackerLinkTarget) {
            this.trackerLinkTarget.hidden = !trackers;
            this.trackerLinkTarget.textContent = this.text('text[tracker_list_link]');
        }
        const doNotSell = this.element.querySelector('#consent-do-not-sell-enabled')?.checked === true;
        if (this.hasDoNotSellLinkTarget) {
            this.doNotSellLinkTarget.hidden = !doNotSell;
            this.doNotSellLinkTarget.textContent = this.text('text[do_not_sell_link]');
        }
        this.privacyTarget.hidden = privacyLink.hidden && !requests && !trackers && !doNotSell;
        this.updateRequestPreview(requests);
        this.updateTrackerPreview(trackers);
        this.updateDoNotSellPreview(doNotSell, requests);

        const show = (this.field('buttons[show]')?.value || 'reject,accept,save').split(',');
        this.categoriesTarget.hidden = !show.includes('save');
        this.legendTarget.textContent = this.text('text[categories_legend]');
        for (const label of this.categoriesTarget.querySelectorAll('[data-category]')) {
            label.textContent = this.text(`text[categories][${label.dataset.category}]`);
        }
        // The banner falls back to its default wording when {tags} is missing.
        let tagsTemplate = this.text('text[category_tags]');
        if (!tagsTemplate.includes('{tags}')) tagsTemplate = this.field('text[category_tags]')?.dataset.default || '{tags}';
        for (const line of this.categoriesTarget.querySelectorAll('[data-category-tags]')) {
            line.textContent = tagsTemplate.split('{tags}').join(line.dataset.categoryTags);
        }
        const bar = this.field('layout')?.value === 'bar';
        this.bannerTarget.classList.toggle('ac-consent--bar', bar);
        if (this.hasBarNoteTarget) this.barNoteTarget.hidden = !bar;
        for (const input of this.element.querySelectorAll('[data-precheck-category]')) {
            const cat = input.dataset.precheckCategory;
            const previewCb = this.element.querySelector('[data-preview-checkbox="' + cat + '"]');
            if (previewCb) {
                previewCb.checked = input.checked;
            }
        }
        this.buttonsTarget.replaceChildren(...show.map((button) => {
            const node = document.createElement('button');
            node.type = 'button';
            node.textContent = this.text(`text[${button}]`);
            return node;
        }));

        const reopen = this.field('buttons[reopen]')?.value || 'bottom-left';
        this.reopenTarget.hidden = reopen === 'hidden';
        this.reopenTarget.classList.toggle('ac-consent-open--right', reopen === 'bottom-right');
        this.reopenTarget.textContent = this.text('text[reopen]');

        const colors = {};
        for (const input of this.element.querySelectorAll('input[type="color"][data-theme-key]')) {
            const key = input.dataset.themeKey;
            colors[key] = input.value.toUpperCase();
            const nodes = [this.bannerTarget, this.reopenTarget, ...this.requestBannerTargets, ...this.trackerBannerTargets, ...this.doNotSellBannerTargets];
            for (const node of nodes) node.style.setProperty('--ac-' + key.replaceAll('_', '-'), input.value);
        }
        for (const code of this.colorValueTargets) code.textContent = colors[code.dataset.themeKey] || '';
        this.contrastTarget.textContent = this.contrastMessage(colors);
    }

    // The privacy request form as visitors see it: its wording and the chosen request types.
    // Settings, wording and preview text that belong to the other provider are hidden.
    updateRequestPreview(enabled) {
        const provider = this.element.querySelector('[name="privacy_requests[provider]"]:checked')?.value || 'grant';
        for (const node of this.element.querySelectorAll('[data-request-provider]')) {
            node.hidden = node.dataset.requestProvider !== provider;
        }
        if (!this.hasRequestPreviewTarget) return;
        this.requestPreviewTarget.hidden = !enabled;
        for (const node of this.requestPreviewTarget.querySelectorAll('[data-request-text]')) {
            node.textContent = this.text(`text[${node.dataset.requestText}]`);
        }
        for (const label of this.requestPreviewTarget.querySelectorAll('[data-request-kind-preview]')) {
            const box = this.element.querySelector(`[data-request-kind="${label.dataset.requestKindPreview}"]`);
            label.hidden = !box?.checked;
        }
    }

    // The tracker list as visitors see it: its wording and the category labels.
    updateTrackerPreview(enabled) {
        if (!this.hasTrackerPreviewTarget) return;
        this.trackerPreviewTarget.hidden = !enabled;
        for (const node of this.trackerPreviewTarget.querySelectorAll('[data-tracker-text]')) {
            node.textContent = this.text(`text[${node.dataset.trackerText}]`);
        }
        for (const node of this.trackerPreviewTarget.querySelectorAll('[data-category-label]')) {
            const label = this.text(`text[categories][${node.dataset.categoryLabel}]`);
            if (label) node.textContent = label;
        }
    }

    // The California view as visitors see it, for a visitor who has not opted out.
    updateDoNotSellPreview(enabled, requests) {
        if (!this.hasDoNotSellPreviewTarget) return;
        const preview = this.doNotSellPreviewTarget;
        preview.hidden = !enabled;
        for (const node of preview.querySelectorAll('[data-dns-text]')) {
            node.textContent = this.text(`text[${node.dataset.dnsText}]`);
        }
        const line = preview.querySelector('[data-dns-categories]');
        if (line) {
            const names = line.dataset.dnsCategories ? line.dataset.dnsCategories.split(',') : [];
            const saved = JSON.parse(line.dataset.dnsLabels || '[]');
            const labels = names.map((name, i) => this.text(`text[categories][${name}]`) || saved[i]);
            line.textContent = labels.length
                ? this.text('text[do_not_sell_categories]').replace('{categories}', labels.join(', '))
                : this.text('text[do_not_sell_no_categories]');
        }
        const request = preview.querySelector('[data-dns-request]');
        const optOut = this.element.querySelector('[data-request-kind="opt_out"]')?.checked === true;
        if (request) request.hidden = !(requests && optOut);
    }

    contrastMessage(colors) {
        if (!colors.background) return '';
        const problems = [];
        for (const [foreground, background, label] of readable) {
            const ratio = contrastRatio(colors[foreground], colors[background]);
            if (ratio < 4.5) problems.push(`${label}: ${ratio.toFixed(2)}:1, needs 4.5:1`);
        }
        const edge = Math.max(contrastRatio(colors.button_background, colors.background), contrastRatio(colors.button_border, colors.background));
        if (edge < 3) problems.push(`Button edge against the background: ${edge.toFixed(2)}:1, needs 3:1`);
        return problems.length ? 'Contrast too low. ' + problems.join('. ') + '.' : 'Contrast checks pass.';
    }

    resetColors() {
        for (const input of this.element.querySelectorAll('input[type="color"][data-default]')) input.value = input.dataset.default;
        this.update();
    }
}
