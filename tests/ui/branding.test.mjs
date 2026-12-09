import { afterEach, expect, test } from 'vitest';
import { createApp, h } from 'vue';
import Logo from '../../resources/js/Components/ApplicationLogo.vue';
import Illustration from '../../resources/js/Components/AuntheticationIllustration.vue';
import Icon from '../../resources/js/Components/Icon.vue';

let app;
afterEach(() => { app?.unmount(); document.body.innerHTML = ''; });
const render = (component, props = {}) => {
  const host = document.createElement('div'); document.body.append(host);
  app = createApp({ render: () => h(component, props) }); app.mount(host);
  return host;
};
test('original Seratus mark is accessible and retains caller sizing', () => {
  const host = render(Logo, { class: 'w-8 h-8' });
  const svg = host.querySelector('svg');
  expect(svg.getAttribute('aria-label')).toBe('Seratus Art');
  expect(svg.getAttribute('viewBox')).toBe('0 0 64 64');
  expect(svg.classList.contains('w-8')).toBe(true);
  expect(host.innerHTML).not.toContain('M305.8 81.125');
});
test('auth decoration uses original mark and MIT Heroicons, with no remote media', () => {
  const host = render(Illustration, { type: 'login', class: 'w-72' });
  expect(host.textContent).toContain('SERATUS ART');
  expect(host.querySelectorAll('svg').length).toBe(2);
  expect(host.querySelector('img, image, script, iframe')).toBeNull();
  expect(host.innerHTML).not.toContain('270.75986');
});
test('auth illustration preserves the existing conditional prop contract', () => {
  const host = render(Illustration, { type: 'other' });
  expect(host.querySelector('svg')).toBeNull();
});
test('no-data graphic is an inherited-size decorative icon, not copied artwork', () => {
  const host = render(Icon, { name: 'nodata', class: 'h-16' });
  const svg = host.querySelector('svg');
  expect(svg.getAttribute('aria-hidden')).toBe('true');
  expect(svg.classList.contains('h-16')).toBe(true);
  expect(host.innerHTML).not.toContain('M687.3279,276.08691');
});
