// The existing calculator formulas, separated from Vue for deterministic tests.
export const formatCurrency = (value) => new Intl.NumberFormat('id-ID', {
  style: 'currency', currency: 'IDR', maximumFractionDigits: 0,
}).format(value).replace(/\./g, ',');

export const formatDimension = (value) => {
  value = value.replace(/[^0-9.]/g, '');
  let parts = value.split('.');
  if (parts.length > 2) parts = [parts[0], parts.slice(1).join('')];
  parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  return parts.join('.');
};

export const formatNumber = (value) => {
  if (!value) return '';
  return value.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
};

export const unformatNumber = (value) => {
  if (!value) return '';
  return value.replace(/[^0-9]/g, '');
};

export const parseNumber = (value) => {
  if (typeof value === 'string') return parseFloat(value.replace(/,/g, '')) || 0;
  return typeof value === 'number' ? value : 0;
};

export const calculateVolume = (length, width, height, divisor, weight, extraLength, extraWidth, extraHeight) => {
  const parsedLength = parseNumber(length);
  const parsedWidth = parseNumber(width);
  const parsedHeight = parseNumber(height);
  const parsedWeight = parseNumber(weight);
  const calculatedVolume = (((parsedLength + parseNumber(extraLength)) * (parsedWidth + parseNumber(extraWidth)) * (parsedHeight + parseNumber(extraHeight))) / divisor) * 1000;
  if (parsedLength <= 0 || parsedWidth <= 0 || parsedHeight <= 0) return 0;
  if (parsedWeight > calculatedVolume) return parsedWeight;
  return calculatedVolume.toFixed(0);
};

export const calculateProductPrices = (production, toKurasi, toCustomer, other) => {
  const productionCost = parseNumber(production);
  const shippingKurasi = parseNumber(toKurasi);
  const shippingCustomer = parseNumber(toCustomer);
  const otherCost = parseNumber(other);
  return {
    local: Math.ceil((productionCost + otherCost) / (1 - (0.33 + 0.1)) / 10000) * 10000,
    abroad: Math.ceil(((productionCost + shippingKurasi + shippingCustomer + otherCost) * 2.5 - shippingCustomer) / 10000) * 10000,
  };
};
