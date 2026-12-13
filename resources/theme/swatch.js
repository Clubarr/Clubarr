// A color sample is data. Never accept arbitrary style objects or CSS expressions.
export const swatchColor = value => ({ backgroundColor: typeof value === 'string' && /^#[0-9a-f]{3,8}$/i.test(value) ? value : 'transparent' });
