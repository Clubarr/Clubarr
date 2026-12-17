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

// Statistical measures are data, not arbitrary CSS. Preserve the existing
// nonzero visibility floor while rejecting invalid and oversized inputs.
function statRatio(value, maximum, minimum) {
    if (!Number.isFinite(value) || !Number.isFinite(maximum) || value <= 0 || maximum <= 0) return 0;
    return Math.max(minimum, ratio(Math.min(value, maximum) / maximum * 100));
}
export const memberStatColumn = (value, maximum) => ({ height: statRatio(value, maximum, 2) + '%' });
export const memberStatMeter = (value, maximum) => ({ width: statRatio(value, maximum, 3) + '%' });
