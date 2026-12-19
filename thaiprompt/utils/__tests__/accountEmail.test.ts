/**
 * isDeliverableEmail — ต้องตัดสินตรงกับ server (App\Support\AccountEmail::isDeliverable)
 * รัน: npx jest utils/__tests__/accountEmail.test.ts
 */
import { isDeliverableEmail } from '../accountEmail';

describe('isDeliverableEmail', () => {
  it('accepts real mailboxes', () => {
    expect(isDeliverableEmail('somchai@gmail.com')).toBe(true);
    expect(isDeliverableEmail(' Shop@Example.co.th ')).toBe(true);
    expect(isDeliverableEmail('a@mail.thaiprompt.com')).toBe(true);
  });

  it('rejects the synthetic emails that one-tap sign-ups get', () => {
    expect(isDeliverableEmail('lineoauth_U123@thaiprompt.local')).toBe(false);
    expect(isDeliverableEmail('fb_1@Thaiprompt.Local.')).toBe(false);
    expect(isDeliverableEmail('line_U1@line.local')).toBe(false);
    expect(isDeliverableEmail('U1234@line.user')).toBe(false);
    expect(isDeliverableEmail('x@sub.line.user')).toBe(false);
    expect(isDeliverableEmail('deleted+5@invalid')).toBe(false);
    expect(isDeliverableEmail('a@b.test')).toBe(false);
  });

  it('rejects empty and malformed values', () => {
    expect(isDeliverableEmail('')).toBe(false);
    expect(isDeliverableEmail(null)).toBe(false);
    expect(isDeliverableEmail(undefined)).toBe(false);
    expect(isDeliverableEmail('no-at-sign')).toBe(false);
    expect(isDeliverableEmail('two words@gmail.com')).toBe(false);
  });
});
