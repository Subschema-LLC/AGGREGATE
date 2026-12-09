import { Controller } from '@hotwired/stimulus';

const STORAGE_KEY = 'aggregate_selected_scope';
const COOKIE_SCOPE = 'aggregate_scope';
const COOKIE_SITE = 'aggregate_site';
const COOKIE_TOKEN = 'aggregate_token';

/**
 * Global website/group selector:
 * - Persists chosen scope in localStorage and cookies (no DB storage)
 * - Expands matching website and group cards across views without hiding other items
 * - Sorts matching sites and groups to the top of list views
 * - Drives pages scoped by it (Collection controls, Data model, Tag Manager, Consent Manager,
 *   Setup). Each carries a form[data-scope-form] saying which scope it shows, which it can edit
 *   and how to ask for one. The choice is kept through refreshes and moves between pages: a page
 *   that shows another scope reloads into the chosen one, and a page that cannot edit the choice
 *   hides its form and says so, so the selector and the page never disagree. An address that
 *   names a scope (such as ?site=) is a deliberate choice and becomes the selection.
 */

export default class extends Controller {
    connect() {
        this.selectElement = this.element.tagName === 'SELECT' ? this.element : this.element.querySelector('select');
        if (!this.selectElement) return;

        this.initOriginalOrder();
        this.restoreSelection();
    }

    initOriginalOrder() {
        const root = this.element.ownerDocument || document;
        const websiteCards = root.querySelectorAll('[data-website-card]');
        websiteCards.forEach((card, index) => {
            if (card.dataset && !card.dataset.originalIndex) {
                card.dataset.originalIndex = String(index);
            }
        });

        const groupCards = root.querySelectorAll('[data-group-card]');
        groupCards.forEach((card, index) => {
            if (card.dataset && !card.dataset.originalIndex) {
                card.dataset.originalIndex = String(index);
            }
        });
    }

    restoreSelection() {
        const form = this.scopeForm();
        if (form) {
            this.restoreOnScopedPage(form);
            return;
        }

        const savedScope = this.validScope(this.getStoredScope());
        if (savedScope) {
            this.select(savedScope);
            return;
        }

        const currentVal = this.selectElement.value || 'all';
        this.applyScope(currentVal, false);
    }

    restoreOnScopedPage(form) {
        const page = this.pageScope(form);
        const stored = this.validScope(this.getStoredScope());
        const target = (this.addressNamesScope(page) || !stored) ? (page.shows || stored) : stored;
        if (!target) {
            this.applyScope(this.selectElement.value || 'all', false);
            return;
        }

        this.select(target);
        if (target === page.shows) return;
        if (this.accepts(page, target)) {
            this.navigate(form, page, target);
        } else {
            this.showUnsupported(form, target);
        }
    }

    select(val) {
        this.selectElement.value = val;
        this.saveScope(val);
        this.syncAllSelects(val);
        this.applyScope(val, false);
    }

    validScope(val) {
        if (!val) return null;
        const options = Array.from(this.selectElement?.options || []);
        return options.some((opt) => opt.value === val) ? val : null;
    }

    scopeForm() {
        const root = this.element.ownerDocument || document;
        return root.querySelector('form[data-scope-form]');
    }

    pageScope(form) {
        const data = form.dataset || {};
        let shows = data.scopeShows || '';
        if (shows.startsWith('token:')) shows = this.scopeForToken(shows.slice(6)) || '';
        return {
            param: data.scopeParam || '',
            format: data.scopeFormat || 'scope',
            shows: this.validScope(shows),
            accepts: (data.scopeAccepts || '').split(/\s+/).filter(Boolean),
        };
    }

    accepts(page, val) {
        if (page.accepts.includes(val)) return true;
        const option = this.optionFor(val);
        const token = option?.dataset?.token;
        return Boolean(val.startsWith('website:') && token && page.accepts.includes(`token:${token}`));
    }

    optionFor(val) {
        return Array.from(this.selectElement?.options || []).find((opt) => opt.value === val) || null;
    }

    paramValue(page, val) {
        const option = this.optionFor(val);
        if (page.format === 'token') return option?.dataset?.token || '';
        if (page.format === 'site') {
            if (val === 'all') return '';
            return option?.dataset?.siteId || (val.startsWith('website:') ? val.slice(8) : '');
        }
        return val === 'all' ? 'deployment' : val;
    }

    location() {
        const root = this.element.ownerDocument || document;
        return root.defaultView?.location || (typeof window !== 'undefined' ? window.location : null);
    }

    addressNamesScope(page) {
        const search = this.location()?.search || '';
        return Boolean(page.param) && new URLSearchParams(search).has(page.param);
    }

    navigate(form, page, val) {
        // Both copies of the toolbar run this controller; the page reloads once.
        if (form.dataset?.scopeNavigating) return;
        const input = form.querySelector('[data-scope-input]');
        if (!input) return;
        if (form.dataset) form.dataset.scopeNavigating = '1';
        input.value = this.paramValue(page, val);
        form.submit();
    }

    showUnsupported(form, val) {
        const bar = form.closest?.('[data-scope-bar]');
        if (!bar) return;
        const option = this.optionFor(val);
        let kind = 'Website';
        if (val === 'all') kind = 'All websites';
        else if (val.startsWith('group:')) kind = option?.parentElement?.label || 'Group';
        const name = val === 'all' ? 'All websites' : (option?.textContent || val).trim();

        const current = bar.querySelector('[data-scope-bar-current]');
        const unsupported = bar.querySelector('[data-scope-bar-unsupported]');
        if (current) current.hidden = true;
        if (unsupported) unsupported.hidden = false;
        const kindLabel = bar.querySelector('[data-scope-bar-choice-kind]');
        const nameLabel = bar.querySelector('[data-scope-bar-choice]');
        if (kindLabel) kindLabel.textContent = kind;
        if (nameLabel) nameLabel.textContent = name;
        bar.classList?.remove('is-warning', 'is-info');
        bar.classList?.add(val.startsWith('group:') ? 'is-warning' : 'is-info');
        if (bar.dataset) bar.dataset.scopeUnsupported = val;

        // The page's form belongs to the scope it loaded, which is not the one selected.
        for (let el = bar.nextElementSibling; el; el = el.nextElementSibling) {
            if (!el.hidden) {
                el.hidden = true;
                if (el.dataset) el.dataset.scopeHidden = '1';
            }
        }
        this.forgetAddressScope(this.pageScope(form));
    }

    forgetAddressScope(page) {
        const loc = this.location();
        const history = (this.element.ownerDocument || document).defaultView?.history;
        if (!loc || !history?.replaceState || !page.param) return;
        const url = new URL(loc.href);
        if (!url.searchParams.has(page.param)) return;
        url.searchParams.delete(page.param);
        history.replaceState(history.state, '', url.toString());
    }

    change(event) {
        const val = event?.target?.value || this.selectElement.value || 'all';
        this.saveScope(val);
        this.syncAllSelects(val);
        this.applyScope(val, true);
    }

    scopeForToken(token) {
        const option = Array.from(this.selectElement?.options || []).find((opt) => opt.dataset?.token === token);
        return option ? option.value : null;
    }

    getStoredScope() {
        try {
            if (typeof localStorage !== 'undefined' && localStorage) {
                const stored = localStorage.getItem(STORAGE_KEY);
                if (stored) return stored;
            }
        } catch (_) {}
        return this.scopeFromCookie();
    }

    scopeFromCookie() {
        const doc = this.element.ownerDocument || document;
        const cookies = typeof doc?.cookie === 'string' ? doc.cookie : '';
        const match = cookies.split(';').map((part) => part.trim()).find((part) => part.startsWith(`${COOKIE_SCOPE}=`));
        if (!match) return null;
        const value = decodeURIComponent(match.slice(COOKIE_SCOPE.length + 1));
        return value === 'deployment' ? 'all' : (value || null);
    }

    saveScope(val) {
        try {
            if (typeof localStorage !== 'undefined' && localStorage) {
                localStorage.setItem(STORAGE_KEY, val);
            }
        } catch (_) {}

        const selectedOption = this.selectElement ? this.selectElement.querySelector(`option[value="${val}"]`) : null;
        const siteId = selectedOption?.dataset?.siteId || (val.startsWith('website:') ? val.slice(8) : '');
        const token = selectedOption?.dataset?.token || '';

        const scopeCookieValue = val === 'all' ? 'deployment' : val;
        this.setCookie(COOKIE_SCOPE, scopeCookieValue);
        this.setCookie(COOKIE_SITE, siteId);
        this.setCookie(COOKIE_TOKEN, token);
    }

    setCookie(name, value) {
        const maxAge = value ? 31536000 : 0;
        const doc = this.element.ownerDocument || document;
        if (doc && typeof doc === 'object') {
            doc.cookie = `${name}=${encodeURIComponent(value)}; path=/; max-age=${maxAge}; SameSite=Lax`;
        }
    }

    syncAllSelects(val) {
        if (this.selectElement && this.selectElement.value !== val) {
            this.selectElement.value = val;
        }
        const root = this.element.ownerDocument || document;
        const selects = root.querySelectorAll('.global-website-select');
        selects.forEach((sel) => {
            if (sel.value !== val) {
                sel.value = val;
            }
        });
    }

    applyScope(val, isUserAction) {
        const root = this.element.ownerDocument || document;

        // 1. Apply to Website cards
        const websiteCards = Array.from(root.querySelectorAll('[data-website-card]'));
        if (websiteCards.length > 0) {
            this.applyToWebsiteCards(websiteCards, val);
        }

        // 2. Apply to Website Group cards
        const groupCards = Array.from(root.querySelectorAll('[data-group-card]'));
        if (groupCards.length > 0) {
            this.applyToGroupCards(groupCards, val);
        }

        // 3. If triggered by direct user action and on a feature page, sync in-page view
        if (isUserAction) {
            this.handleInPageNavigation(val);
        }
    }

    applyToWebsiteCards(cards, val) {
        const selectedOption = this.selectElement?.querySelector?.(`option[value="${val}"]`);
        const targetSiteId = selectedOption?.dataset?.siteId || (val.startsWith('website:') ? val.slice(8) : null);
        const targetToken = selectedOption?.dataset?.token || null;
        const targetGroupId = selectedOption?.dataset?.groupId || (val.startsWith('group:') ? val.slice(6) : null);

        const container = cards[0]?.parentElement;

        if (val === 'all' || !val) {
            cards.sort((a, b) => Number(a.dataset?.originalIndex || 0) - Number(b.dataset?.originalIndex || 0));
            cards.forEach((card) => {
                card.classList?.remove('is-scope-matched');
                const badge = card.querySelector?.('[data-scope-matched-badge]');
                if (badge) badge.hidden = true;
                if (container && card.parentElement === container) {
                    container.appendChild(card);
                }
            });
            return;
        }

        const matching = [];
        const nonMatching = [];

        cards.forEach((card) => {
            const cardToken = card.dataset?.websiteToken;
            const cardSiteId = card.dataset?.websiteId;
            const cardGroup = card.dataset?.websiteGroup;

            let isMatch = false;
            if (val.startsWith('website:')) {
                isMatch = (targetSiteId && cardSiteId === targetSiteId) || (targetToken && cardToken === targetToken);
            } else if (val.startsWith('group:')) {
                isMatch = Boolean(targetGroupId && cardGroup === targetGroupId);
            }

            const badge = card.querySelector?.('[data-scope-matched-badge]');

            if (isMatch) {
                card.open = true;
                card.classList?.add('is-scope-matched');
                if (badge) badge.hidden = false;
                matching.push(card);
            } else {
                card.open = false;
                card.classList?.remove('is-scope-matched');
                if (badge) badge.hidden = true;
                nonMatching.push(card);
            }
        });

        // Arrange selected sites / groups on top, keeping relative original order
        matching.sort((a, b) => Number(a.dataset?.originalIndex || 0) - Number(b.dataset?.originalIndex || 0));
        nonMatching.sort((a, b) => Number(a.dataset?.originalIndex || 0) - Number(b.dataset?.originalIndex || 0));

        if (container) {
            matching.forEach((card) => container.appendChild(card));
            nonMatching.forEach((card) => container.appendChild(card));
        }
    }

    applyToGroupCards(groupCards, val) {
        const selectedOption = this.selectElement?.querySelector?.(`option[value="${val}"]`);
        const targetGroupId = val.startsWith('group:')
            ? val.slice(6)
            : (selectedOption?.dataset?.groupId || null);

        const container = groupCards[0]?.parentElement;

        if (val === 'all' || !targetGroupId) {
            groupCards.sort((a, b) => Number(a.dataset?.originalIndex || 0) - Number(b.dataset?.originalIndex || 0));
            groupCards.forEach((card) => {
                card.classList?.remove('is-scope-matched');
                const badge = card.querySelector?.('[data-scope-matched-badge]');
                if (badge) badge.hidden = true;
                if (container && card.parentElement === container) {
                    container.appendChild(card);
                }
            });
            return;
        }

        const matching = [];
        const nonMatching = [];

        groupCards.forEach((card) => {
            const isMatch = card.dataset?.groupCard === targetGroupId;
            const badge = card.querySelector?.('[data-scope-matched-badge]');

            if (isMatch) {
                card.classList?.add('is-scope-matched');
                if (badge) badge.hidden = false;
                if (card.classList?.contains('is-collapsible-card')) {
                    card.classList.remove('is-collapsed');
                    const header = card.querySelector?.('.collapsible-card-header');
                    if (header) header.setAttribute('aria-expanded', 'true');
                } else if ('open' in card) {
                    card.open = true;
                }
                matching.push(card);
            } else {
                card.classList?.remove('is-scope-matched');
                if (badge) badge.hidden = true;
                nonMatching.push(card);
            }
        });

        matching.sort((a, b) => Number(a.dataset?.originalIndex || 0) - Number(b.dataset?.originalIndex || 0));
        nonMatching.sort((a, b) => Number(a.dataset?.originalIndex || 0) - Number(b.dataset?.originalIndex || 0));

        if (container) {
            matching.forEach((card) => container.appendChild(card));
            nonMatching.forEach((card) => container.appendChild(card));
        }
    }

    handleInPageNavigation(val) {
        const form = this.scopeForm();
        if (!form) return;
        const page = this.pageScope(form);
        if (val === page.shows && !this.isUnsupportedShown(form)) return;
        if (this.accepts(page, val)) {
            this.navigate(form, page, val);
        } else {
            this.showUnsupported(form, val);
        }
    }

    isUnsupportedShown(form) {
        return Boolean(form.closest?.('[data-scope-bar]')?.dataset?.scopeUnsupported);
    }
}
