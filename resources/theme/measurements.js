import { chartHeight } from './geometry.js';

// The only inputs here are measurements. No selector, property or CSS text
// can come from an API response.
function ratio(value) {
    return Number.isFinite(value) ? Math.min(100, Math.max(0, value)) : 0;
}
export const meter = percent => ({ width: ratio(percent) + '%' });
export const column = percent => ({ height: ratio(percent) + '%' });
export const tabCount = count => ({ '--mx-tabs': Number.isSafeInteger(count) && count > 0 ? count : 1 });
export const chartBox = height => ({ height: (Number.isFinite(height) && height > 0 ? height : chartHeight.series) + 'px' });
export const anchor = (left, top) => ({ left: ratio(left) + '%', top: ratio(top) + '%' });
