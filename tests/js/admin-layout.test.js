import { initNavigation } from '../../resources/js/menu.js';
import { initUserMenu } from '../../resources/js/usermenu.js';
import { loadFixture } from './helpers.js';

const text = (node) => node.textContent.replace(/\s+/g, ' ').trim();

describe('admin layout', () => {
  beforeEach(() => {
    loadFixture('admin-layout');
  });

  test('a skip link first, then the app bar, the sidebar and the main landmark', () => {
    const skip = document.querySelector('main a, body a');
    expect(skip.classList.contains('caelrik-skip-link')).toBe(true);
    expect(skip.getAttribute('href')).toBe('#app-main');
    const main = document.getElementById('app-main');
    expect(main.tagName).toBe('MAIN');
    expect(main.querySelector('h1').textContent).toBe('Ada Lovelace');
    expect(document.querySelector('header .navbar-brand').getAttribute('href')).toBe('/');

    const toggle = document.querySelector('.caelrik-appbar-toggle');
    expect(toggle.getAttribute('aria-label')).toBe('Open navigation');
    expect(toggle.getAttribute('aria-controls')).toBe('app-sidebar');
    const sidebar = document.getElementById('app-sidebar');
    expect(sidebar.classList.contains('offcanvas-lg')).toBe(true);
    expect(document.getElementById(sidebar.getAttribute('aria-labelledby')).textContent).toBe('Navigation');
  });

  test('the navigation marks the current section and opens its group', () => {
    const nav = document.querySelector('nav.caelrik-nav');
    expect(nav.getAttribute('aria-label')).toBe('Main');
    // /members/42 is not a link of its own: its section, All members, is current.
    const current = nav.querySelector('[aria-current]');
    expect(text(current)).toBe('All members');
    expect(current.getAttribute('aria-current')).toBe('true');
    expect(current.closest('details').open).toBe(true);
    expect(text(nav.querySelector('a[href="/members/invitations"]'))).toBe('Invitations 3');
  });

  test('the breadcrumb ends with the current page, not a link', () => {
    const crumbs = document.querySelector('nav.caelrik-breadcrumb');
    expect(crumbs.getAttribute('aria-label')).toBe('Breadcrumb');
    const items = crumbs.querySelectorAll('li');
    expect(items).toHaveLength(3);
    expect(items[2].getAttribute('aria-current')).toBe('page');
    expect(items[2].querySelector('a')).toBeNull();
  });

  test('the user menu: Escape closes it and returns focus; a click or focus elsewhere closes it', () => {
    const menu = document.querySelector('.caelrik-usermenu');
    const summary = menu.querySelector('summary');
    initUserMenu(menu);
    expect(summary.querySelector('.caelrik-usermenu-initials').textContent).toBe('AL');
    expect(summary.querySelector('.caelrik-usermenu-name').textContent).toBe('Ada Lovelace');
    expect(summary.querySelector('.caelrik-usermenu-initials').getAttribute('aria-hidden')).toBe('true');

    menu.open = true;
    const profile = menu.querySelector('a[href="/profile"]');
    profile.focus();
    profile.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    expect(menu.open).toBe(false);
    expect(document.activeElement).toBe(summary);

    menu.open = true;
    document.getElementById('app-main').dispatchEvent(new Event('pointerdown', { bubbles: true }));
    expect(menu.open).toBe(false);

    menu.open = true;
    profile.focus();
    profile.dispatchEvent(new FocusEvent('focusout', { bubbles: true, relatedTarget: document.querySelector('.navbar-brand') }));
    expect(menu.open).toBe(false);
  });

  test('the user menu holds links and actions, and the user\'s detail', () => {
    const panel = document.querySelector('.caelrik-usermenu-panel');
    expect(panel.querySelector('.caelrik-usermenu-detail').textContent).toBe('ada@example.com');
    expect(panel.querySelector('form.caelrik-action').getAttribute('action')).toBe('/logout');
    expect(panel.querySelector('.caelrik-usermenu-divider').getAttribute('aria-hidden')).toBe('true');
  });
});

describe('admin layout: top navigation, sections and slots', () => {
  beforeEach(() => {
    window.localStorage.clear();
    loadFixture('admin-layout-more');
  });

  test('the navigation is a bar in the app bar on wide screens, and the drawer on small ones', () => {
    const bar = document.querySelector('header .caelrik-appbar-nav');
    expect(bar.classList.contains('d-none')).toBe(true);
    expect(bar.classList.contains('d-lg-flex')).toBe(true);
    const barNav = bar.querySelector('nav');
    expect(barNav.id).toBe('top-bar');
    expect(barNav.classList.contains('caelrik-nav-horizontal')).toBe(true);
    // In a bar, a section is a group that drops down.
    expect(barNav.querySelector('details summary').textContent).toBe('Admin');

    // The sidebar stays on wide screens for its header, its other navigation and its footer;
    // the first navigation in it is only the drawer's, on small screens.
    const sidebar = document.getElementById('app2-sidebar');
    expect(sidebar.classList.contains('d-lg-none')).toBe(false);
    expect(sidebar.querySelector('#top').parentElement.classList.contains('d-lg-none')).toBe(true);
    expect(document.querySelector('.caelrik-appbar-toggle').getAttribute('aria-controls')).toBe('app2-sidebar');
  });

  test('a section has a heading that names its links; a link left out is not there', () => {
    const nav = document.getElementById('top');
    const heading = nav.querySelector('.caelrik-nav-section > .caelrik-nav-heading');
    expect(heading.textContent).toBe('Admin');
    const list = nav.querySelector('.caelrik-nav-section > ul');
    expect(list.getAttribute('aria-labelledby')).toBe(heading.id);
    expect(list.querySelector('a[href="/users"]').getAttribute('aria-current')).toBe('page');
    expect(document.querySelector('a[href="/roles"]')).toBeNull();
    expect(nav.querySelector('a[href="/reports"] .badge').classList.contains('text-bg-danger')).toBe(true);
  });

  test('the sidebar has a header, two navigations and a footer; the page a description, actions and a footer', () => {
    const content = document.querySelector('#app2-sidebar .caelrik-admin-sidebar-content');
    expect(text(content.querySelector('.caelrik-admin-sidebar-header'))).toBe('Team Acme');
    expect([...content.querySelectorAll('nav')].map((nav) => nav.getAttribute('aria-label'))).toEqual(['Main', 'More']);
    expect(text(content.querySelector('.caelrik-admin-sidebar-footer'))).toBe('Version 1.0');
    const guide = content.querySelector('a[href="https://example.com/guide"]');
    expect(guide.getAttribute('target')).toBe('_blank');
    expect(guide.getAttribute('rel')).toBe('noopener noreferrer');

    const header = document.querySelector('#app2-main > .caelrik-admin-header');
    expect(header.querySelector('h1').textContent).toBe('Users');
    expect(header.querySelector('.caelrik-admin-description').textContent).toBe('Everyone who can sign in.');
    expect(header.querySelector('.caelrik-admin-actions a').getAttribute('href')).toBe('/users/new');
    expect(text(document.querySelector('#app2 > footer.caelrik-admin-footer'))).toBe('Acme Ltd.');
  });

  test('remember() keeps the groups a person opened for the next pages', () => {
    const nav = document.getElementById('more');
    expect(JSON.parse(nav.dataset.caelrikOptions)).toEqual({ remember: true });
    initNavigation(nav, { remember: true });
    const group = nav.querySelector('details');
    expect(group.open).toBe(false);
    group.open = true;
    group.dispatchEvent(new Event('toggle'));
    expect(JSON.parse(window.localStorage.getItem('caelrik-nav:more'))).toEqual({ Settings: true });

    loadFixture('admin-layout-more');
    const next = document.getElementById('more');
    initNavigation(next, { remember: true });
    expect(next.querySelector('details').open).toBe(true);
  });
});
