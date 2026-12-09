import { afterEach, describe, expect, test, vi } from 'vitest';
import { createApp, nextTick } from 'vue';

vi.mock('@inertiajs/vue3', () => ({ Head: { template: '<span />' } }));
vi.mock('@/Layouts/AuthenticatedLayout.vue', () => ({ default: { template: '<main><slot /></main>' } }));
vi.mock('@/Components/Breadcrumb.vue', () => ({ default: { template: '<nav />' } }));
import Calculator from '../../resources/js/Pages/PriceCalculator/Index.vue';

let app;
afterEach(() => { app?.unmount(); document.body.innerHTML = ''; });
const start = () => {
  const container = document.createElement('div');
  document.body.append(container);
  app = createApp(Calculator);
  app.mount(container);
};
const input = async (id, value) => {
  const field=document.getElementById(id);
  field.value=value;
  field.dispatchEvent(new Event('input', { bubbles:true }));
  field.dispatchEvent(new Event('change', { bubbles:true }));
  await nextTick();
};

describe('calculator UI with no real server/integration', () => {
  test('focuses production cost and renders initial state', () => {
    start();
    expect(document.activeElement.id).toBe('productionCost');
    expect(document.body.textContent).toContain('Harga Jual Lokal');
    expect(document.body.textContent).toContain('Harga Jual Luar');
  });

  test('formatted input and Calculate action update displayed prices', async () => {
    start();
    await input('productionCost','100000');
    await input('shippingToKurasi','20000');
    await input('shippingToCustomer','30000');
    await input('anotherCost','10000');
    const button = [...document.querySelectorAll('button')].find(button => button.textContent.trim() === 'Kalkulasi');
    expect(button).toBeDefined();
    button.click(); await nextTick();
    expect(document.body.textContent).toMatch(/200,000/);
    expect(document.body.textContent).toMatch(/370,000/);
  });

  test('dimensions, packaging and weight produce reactive volume', async () => {
    start();
    for (const [id,value] of [['panjang','10'],['lebar','20'],['tinggi','30'],['berat','4000'],['extraPanjang','6'],['extraLebar','6'],['extraTinggi','6']]) {
      await input(id,value);
    }
    expect(document.body.textContent).toMatch(/4[,.]000 gram/);
    await input('panjang','1a0.2.3');
    expect(document.getElementById('panjang').value).toBe('10.23');
  });

  test('very small actual weight opens warning and OK clears it', async () => {
    start();
    await input('berat','20');
    document.getElementById('berat').dispatchEvent(new Event('blur'));
    await nextTick();
    expect(document.body.textContent).toContain('Berat Produk Tidak Valid');
    const ok=[...document.querySelectorAll('button')].find(button=>button.textContent.trim()==='OK');
    expect(ok).toBeDefined();
    ok.click(); await nextTick();
    expect(document.getElementById('berat').value).toBe('');
    expect(document.body.textContent).not.toContain('Berat Produk Tidak Valid');
  });
});
