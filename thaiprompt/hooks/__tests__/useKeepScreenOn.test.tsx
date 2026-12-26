/**
 * กันจอดับ: เปิดเฉพาะตอน active · แต่ละหน้าใช้ tag ของตัวเอง · ออกจากหน้าแล้วปล่อย
 *
 * รัน: npx jest hooks/__tests__/useKeepScreenOn.test.tsx
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';
import React from 'react';
import TestRenderer, { act } from 'react-test-renderer';

const mockLocks = new Set<string>();
jest.mock('expo', () => ({
  requireOptionalNativeModule: () => ({
    activate: (tag: string) => {
      mockLocks.add(tag);
      return Promise.resolve();
    },
    deactivate: (tag: string) => {
      mockLocks.delete(tag);
      return Promise.resolve();
    },
  }),
}));
jest.mock('expo-router', () => {
  const R = jest.requireActual('react') as typeof React;
  return { useFocusEffect: (cb: () => void | (() => void)) => R.useEffect(cb, [cb]) };
});

import { useKeepScreenOn } from '../useKeepScreenOn';

const Probe: React.FC<{ name: string; active: boolean }> = ({ name, active }) => {
  useKeepScreenOn(name, active);
  return null;
};

const mount = (el: React.ReactElement): TestRenderer.ReactTestRenderer => {
  let tree!: TestRenderer.ReactTestRenderer;
  act(() => {
    tree = TestRenderer.create(el);
  });
  return tree;
};

describe('useKeepScreenOn', () => {
  beforeEach(() => mockLocks.clear());

  it('มีงาน = กันจอดับ · งานจบ = ปล่อย', () => {
    const tree = mount(<Probe name="rider-job" active={false} />);
    expect(mockLocks.size).toBe(0);
    act(() => tree.update(<Probe name="rider-job" active />));
    expect(mockLocks.size).toBe(1);
    act(() => tree.update(<Probe name="rider-job" active={false} />));
    expect(mockLocks.size).toBe(0);
  });

  it('เปิดซ้อน 2 หน้า ปิดหน้าหนึ่ง → อีกหน้ายังกันจอดับอยู่', () => {
    const first = mount(<Probe name="merchant-orders" active />);
    const second = mount(<Probe name="merchant-orders" active />);
    expect(mockLocks.size).toBe(2);
    act(() => second.unmount());
    expect(mockLocks.size).toBe(1);
    act(() => first.unmount());
    expect(mockLocks.size).toBe(0);
  });
});
