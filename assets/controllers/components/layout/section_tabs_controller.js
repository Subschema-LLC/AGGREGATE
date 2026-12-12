import { Controller } from '@hotwired/stimulus';

/*
 * Tab bars that don't fit show no scrollbar. The bar still scrolls by wheel,
 * swipe, trackpad and keyboard; the clipped edge fades (data-clipped="start
 * end" on the bar, styled in section_tabs.css), an arrow on that edge moves it
 * on, an up-and-down wheel scrolls it sideways while it has somewhere to go,
 * and the current tab opens in view. Keyboard users tab along the links,
 * which scroll themselves into view, so the arrows stay out of the tab order.
 * Without this controller the bar keeps its plain scrollbar. The same rule is
 * written in ALIAS by Subschema for every Subschema app.
 */
export default class extends Controller {
    static targets = ['bar', 'previous', 'next'];

    connect() {
        this.onScroll = () => this.update();
        this.onWheel = event => this.wheel(event);
        this.element.classList.add('is-scroll-managed');
        this.barTarget.addEventListener('scroll', this.onScroll, {passive: true});
        this.barTarget.addEventListener('wheel', this.onWheel, {passive: false});
        const view = this.element.ownerDocument?.defaultView;
        if (view?.ResizeObserver) {
            this.observer = new view.ResizeObserver(this.onScroll);
            this.observer.observe(this.barTarget);
        }
        this.showCurrent();
        this.update();
    }

    disconnect() {
        this.barTarget.removeEventListener('scroll', this.onScroll);
        this.barTarget.removeEventListener('wheel', this.onWheel);
        this.observer?.disconnect();
        this.element.classList.remove('is-scroll-managed');
    }

    update() {
        const bar = this.barTarget;
        const room = bar.scrollWidth - bar.clientWidth;
        const start = room > 1 && bar.scrollLeft > 1;
        const end = room > 1 && bar.scrollLeft < room - 1;
        const clipped = [start ? 'start' : '', end ? 'end' : ''].filter(Boolean).join(' ');
        if (clipped) {
            bar.setAttribute('data-clipped', clipped);
        } else {
            bar.removeAttribute('data-clipped');
        }
        this.previousTarget.hidden = !start;
        this.nextTarget.hidden = !end;
    }

    wheel(event) {
        if (Math.abs(event.deltaY) <= Math.abs(event.deltaX)) return;
        const bar = this.barTarget;
        const before = bar.scrollLeft;
        bar.scrollLeft += event.deltaY;
        // At either end the wheel scrolls the page again.
        if (bar.scrollLeft !== before) event.preventDefault();
    }

    previous() {
        this.step(-1);
    }

    next() {
        this.step(1);
    }

    step(direction) {
        this.barTarget.scrollBy({left: direction * this.barTarget.clientWidth * 0.6, behavior: 'smooth'});
    }

    showCurrent() {
        const bar = this.barTarget;
        const current = bar.querySelector('[aria-current="page"]')?.closest('li');
        if (current && current.offsetLeft + current.offsetWidth > bar.clientWidth) {
            bar.scrollLeft = current.offsetLeft - (bar.clientWidth - current.offsetWidth) / 2;
        }
    }
}
