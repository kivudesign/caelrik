import { compareValues } from '../../resources/js/form-config.js';

describe('bounds for numbers, dates and times', () => {
  test('numbers compare as numbers, ISO dates and times as text', () => {
    expect(compareValues('10', '9')).toBeGreaterThan(0);
    expect(compareValues('-1.5', '.5')).toBeLessThan(0);
    expect(compareValues('09:30', '10:00')).toBeLessThan(0);
    expect(compareValues('2026-11-05T09:30', '2026-11-05T09:30')).toBe(0);
    expect(compareValues('2026-12-01', '2026-11-30')).toBeGreaterThan(0);
  });

  test('a time with seconds equals the same time without them', () => {
    // Browsers add the seconds when the step is under a minute.
    expect(compareValues('17:00:00', '17:00')).toBe(0);
    expect(compareValues('2026-11-05T09:30:00', '2026-11-05T09:30')).toBe(0);
  });
});
