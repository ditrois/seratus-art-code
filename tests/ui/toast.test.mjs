import { afterEach, expect, test, vi } from 'vitest';
import { createApp, h, nextTick, reactive } from 'vue';
import Toast from '../../resources/js/Components/Toast.vue';

let app;
afterEach(() => { app?.unmount(); document.body.innerHTML = ''; vi.useRealTimers(); });
test.each(['success', 'error', 'info', 'warning'])('%s flash is text, never interpreted HTML', async (kind) => {
  vi.useFakeTimers();
  const flash = reactive({});
  const host = document.createElement('div'); document.body.append(host);
  app = createApp({ render: () => h(Toast, { flash }) }); app.mount(host);
  flash[kind] = '<b>nama sintetis</b>';
  await nextTick();
  expect(host.textContent).toContain('<b>nama sintetis</b>');
  expect(host.querySelector('b')).toBeNull();
});
