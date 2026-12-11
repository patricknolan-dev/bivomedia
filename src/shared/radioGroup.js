/**
 * Arrow keys for a role="radiogroup" of buttons: one Tab stop per group
 * (the checked radio has tabindex 0), and the arrows move and select,
 * as native radios do. Selecting is the radio's own click handler.
 */
export function radioGroupKeydown(event) {
    const forward = { ArrowDown: 1, ArrowUp: -1, ArrowRight: 1, ArrowLeft: -1 }[event.key];
    const edge = { Home: 'first', End: 'last' }[event.key];
    if (!forward && !edge) return;

    const radios = Array.from(event.currentTarget.querySelectorAll('[role="radio"]:not([disabled])'));
    const index = radios.indexOf(event.target);
    if (index === -1) return;

    // Left and Right follow the reading direction.
    const rtl = getComputedStyle(event.currentTarget).direction === 'rtl';
    const step = rtl && (event.key === 'ArrowLeft' || event.key === 'ArrowRight') ? -forward : forward;

    let next;
    if (edge === 'first') next = radios[0];
    else if (edge === 'last') next = radios[radios.length - 1];
    else next = radios[(index + step + radios.length) % radios.length];

    event.preventDefault();
    next.focus();
    next.click();
}
