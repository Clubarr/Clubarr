// Presentation defaults for newly created landing blocks. Content and saving stay in Core.
export const landingHeroAppearance = Object.freeze({ height: 'normal', background: 'none' });
export const landingButtonAppearance = Object.freeze({ style: 'secondary' });

export const landingButtonStyle = item => item.style;
export const setLandingButtonStyle = (item, value) => { item.style = value === 'primary' ? 'primary' : 'secondary'; };
