/**
 * Auth Store - จัดการ state ของ authentication
 * ใช้ Zustand สำหรับ state management
 * รองรับ Offline Mode - เก็บข้อมูล user ใน local storage
 */

import { create } from 'zustand';
import * as SecureStore from 'expo-secure-store';
import {
  login as apiLogin,
  logout as apiLogout,
  getCurrentUser,
  validateToken,
  loadAuthToken,
  setAuthHeader,
  setAuthExpiredHandler,
  getLineLoginUrl as apiGetLineLoginUrl,
  lineLoginCallback as apiLineLoginCallback,
  initWebAuth,
  exchangeWebAuthCode,
  generateCodeVerifier,
} from '@/services/api';
import { clearAuthToken } from '@/services/api';
import { setAccountSuspendedHandler } from '@/services/api/client';
import { resetSellerCache } from '@/services/api/merchantApi';
import { resetFreshMarketSellerCache } from '@/services/api/taladsodSellerApi';
import { clearBannerCache } from '@/services/api/bannerApi';
import { getPushIdentity, clearStoredPushToken } from '@/services/notifications';
import { STORAGE_KEYS } from '@/constants';
import * as Network from '@/services/network';
import type { User } from '@/types';
import type { SocialProvider } from '@/utils/webAuth';
import { clearPendingWebAuth, loadPendingWebAuth, savePendingWebAuth } from '@/utils/webAuthStorage';

interface AuthState {
  // State
  user: User | null;
  token: string | null;
  isAuthenticated: boolean;
  isLoading: boolean;
  isInitialized: boolean;
  error: string | null;
  isOfflineMode: boolean;
  lineLoginState: string | null;
  // Web Auth state
  webAuthCodeVerifier: string | null;
  webAuthState: string | null;
  webAuthLoginToken: string | null;
  /** การเข้าสู่ระบบครั้งล่าสุดถูกปฏิเสธเพราะต้องใส่รหัส 2 ชั้น (อ่านผ่าน takeTwoFactorRequired) */
  twoFactorRequired: boolean;

  // Actions
  initialize: () => Promise<void>;
  login: (email: string, password: string) => Promise<boolean>;
  loginWithLine: (referralCode?: string) => Promise<{ success: boolean; authUrl?: string; state?: string; message?: string }>;
  handleLineCallback: (code: string, state: string, referralCode?: string) => Promise<boolean>;
  // Web-Based Login (PKCE) - ปลอดภัยกว่า direct login
  // provider = เว็บพาไปหน้าอนุญาตของ LINE / Facebook / Google ทันที
  // referralCode = รหัสชวนเพื่อน (ถ้ามี) ใช้ตอนสร้างบัญชีใหม่
  loginWithWeb: (deviceId: string, deviceName: string, provider?: SocialProvider, referralCode?: string) => Promise<{ success: boolean; loginUrl?: string; message?: string }>;
  handleWebAuthCallback: (authCode: string, state: string) => Promise<boolean>;
  logout: () => Promise<void>;
  /**
   * ล้าง session ในเครื่องโดยไม่เรียก API logout
   * ใช้หลังลบบัญชีสำเร็จ (server เพิกถอน token ไปแล้ว) หรือบัญชีถูกระงับ
   * @param message ข้อความไทยที่จะแสดงบนหน้า login (ถ้ามี)
   */
  clearSession: (message?: string | null) => Promise<void>;
  refreshUser: () => Promise<void>;
  clearError: () => void;
  /**
   * การเข้าสู่ระบบครั้งล่าสุดต้องใส่รหัส 2 ชั้นไหม — ใช่ = ล้างข้อความแล้วให้หน้าเข้าสู่ระบบเปิดหน้าเว็บต่อ (อ่านได้ครั้งเดียว)
   */
  takeTwoFactorRequired: () => boolean;
  updateUser: (user: Partial<User>) => void;
}

/**
 * บันทึกข้อมูล user ลง SecureStore
 */
const saveUserToStorage = async (user: User): Promise<void> => {
  try {
    await SecureStore.setItemAsync(STORAGE_KEYS.USER_DATA, JSON.stringify(user));
  } catch (error) {
    console.error('Save user to storage error:', error);
  }
};

/**
 * ข้อความจากเซิร์ฟเวอร์ที่แสดงผู้ใช้ได้ต้องเป็นภาษาไทย — ข้อความอังกฤษ (เช่น "Invalid or expired auth code") ใช้ข้อความสำรองแทน
 */
const thaiMessageOr = (message: string | undefined, fallback: string): string =>
  message && /[\u0E00-\u0E7F]/.test(message) ? message : fallback;

/** เซิร์ฟเวอร์ให้เข้าสู่ระบบผ่านหน้าเว็บแทน เพราะบัญชีนี้ต้องใส่รหัส 2 ชั้น */
const TWO_FACTOR_REQUIRED = 'TWO_FACTOR_REQUIRED';

/**
 * โหลดข้อมูล user จาก SecureStore
 */
const loadUserFromStorage = async (): Promise<User | null> => {
  try {
    const userData = await SecureStore.getItemAsync(STORAGE_KEYS.USER_DATA);
    if (userData) {
      return JSON.parse(userData) as User;
    }
    return null;
  } catch (error) {
    console.error('Load user from storage error:', error);
    return null;
  }
};

export const useAuthStore = create<AuthState>((set, get) => ({
  // Initial State
  user: null,
  token: null,
  isAuthenticated: false,
  isLoading: false,
  isInitialized: false,
  error: null,
  isOfflineMode: false,
  lineLoginState: null,
  // Web Auth state
  webAuthCodeVerifier: null,
  webAuthState: null,
  webAuthLoginToken: null,
  twoFactorRequired: false,

  takeTwoFactorRequired: () => {
    const required = get().twoFactorRequired;
    if (required) set({ twoFactorRequired: false, error: null });
    return required;
  },

  /**
   * Initialize - เรียกตอนเปิด app
   * ตรวจสอบว่ามี token อยู่หรือไม่ และยังใช้ได้หรือไม่
   * ถ้า offline จะใช้ข้อมูลจาก local storage
   * มี timeout 10 วินาที เพื่อไม่ให้ค้างนาน
   */
  initialize: async () => {
    const INIT_TIMEOUT = 10000; // 10 seconds timeout

    // Helper function สำหรับ timeout
    const withTimeout = <T>(promise: Promise<T>, ms: number): Promise<T> => {
      return Promise.race([
        promise,
        new Promise<T>((_, reject) =>
          setTimeout(() => reject(new Error('Timeout')), ms)
        ),
      ]);
    };

    try {
      set({ isLoading: true });

      // โหลด token จาก storage
      const token = await loadAuthToken();

      if (!token) {
        set({
          isAuthenticated: false,
          isInitialized: true,
          isLoading: false,
        });
        return;
      }

      // ตั้งค่า header
      setAuthHeader(token);

      // ตรวจสอบว่าออนไลน์หรือไม่ (with timeout)
      let isOnline = false;
      try {
        isOnline = await withTimeout(Network.checkNetworkStatus(), 5000);
      } catch {
        console.log('Network check timeout, assuming offline');
        isOnline = false;
      }

      if (!isOnline) {
        // Offline Mode - โหลดข้อมูล user จาก local storage
        const cachedUser = await loadUserFromStorage();

        if (cachedUser) {
          set({
            user: cachedUser,
            token,
            isAuthenticated: true,
            isInitialized: true,
            isLoading: false,
            isOfflineMode: true,
          });
          return;
        }

        // ไม่มี cached user
        set({
          isAuthenticated: false,
          isInitialized: true,
          isLoading: false,
          isOfflineMode: true,
        });
        return;
      }

      // Online Mode - ตรวจสอบ token (with timeout)
      let isValid = false;
      try {
        isValid = await withTimeout(validateToken(), INIT_TIMEOUT);
      } catch {
        console.log('Token validation timeout');
        isValid = false;
      }

      if (!isValid) {
        // Token หมดอายุ - ลองใช้ cached user
        const cachedUser = await loadUserFromStorage();
        if (cachedUser) {
          set({
            user: cachedUser,
            token: null,
            isAuthenticated: false,
            isInitialized: true,
            isLoading: false,
            isOfflineMode: true,
          });
        } else {
          set({
            user: null,
            token: null,
            isAuthenticated: false,
            isInitialized: true,
            isLoading: false,
          });
        }
        return;
      }

      // ดึงข้อมูล user จาก server (with timeout)
      let user = null;
      try {
        user = await withTimeout(getCurrentUser(), INIT_TIMEOUT);
      } catch {
        console.log('Get user timeout, using cached');
        user = await loadUserFromStorage();
      }

      if (user) {
        // บันทึก user ลง storage สำหรับใช้ offline
        await saveUserToStorage(user);
      }

      set({
        user,
        token,
        isAuthenticated: true,
        isInitialized: true,
        isLoading: false,
        isOfflineMode: false,
      });
    } catch (error) {
      console.error('Initialize error:', error);

      // ลองโหลด cached user
      const cachedUser = await loadUserFromStorage();
      const token = await loadAuthToken();

      if (cachedUser && token) {
        set({
          user: cachedUser,
          token,
          isAuthenticated: true,
          isInitialized: true,
          isLoading: false,
          isOfflineMode: true,
        });
      } else {
        set({
          user: null,
          token: null,
          isAuthenticated: false,
          isInitialized: true,
          isLoading: false,
          error: 'เกิดข้อผิดพลาดในการเริ่มต้นระบบ',
        });
      }
    }
  },

  /**
   * Login - เข้าสู่ระบบ
   */
  login: async (email: string, password: string) => {
    try {
      set({ isLoading: true, error: null });

      const response = await apiLogin(email, password);

      if (response.success && response.data) {
        // บันทึก user ลง storage สำหรับใช้ offline
        await saveUserToStorage(response.data.user);

        set({
          user: response.data.user,
          token: response.data.token,
          isAuthenticated: true,
          isInitialized: true, // ⭐ ตั้งค่า initialized หลัง login สำเร็จ
          isLoading: false,
          isOfflineMode: false,
        });
        return true;
      }

      set({
        error: response.message || 'เข้าสู่ระบบไม่สำเร็จ',
        twoFactorRequired: response.code === TWO_FACTOR_REQUIRED,
        isLoading: false,
      });
      return false;
    } catch (error) {
      console.error('Login error:', error);
      set({
        error: 'เกิดข้อผิดพลาดในการเข้าสู่ระบบ',
        isLoading: false,
      });
      return false;
    }
  },

  /**
   * Login with LINE - ขอ URL สำหรับ LINE Login
   * @param referralCode รหัสชวนเพื่อน (เซิร์ฟเวอร์จำไว้คู่กับ state)
   * @returns authUrl สำหรับเปิดใน WebBrowser + state ของรอบนี้
   */
  loginWithLine: async (referralCode?: string) => {
    try {
      set({ isLoading: true, error: null });

      const response = await apiGetLineLoginUrl(referralCode);

      if (response.success && response.data) {
        set({ lineLoginState: response.data.state, isLoading: false });
        return {
          success: true,
          authUrl: response.data.authUrl,
          state: response.data.state,
        };
      }

      set({
        error: response.message || 'ไม่สามารถเชื่อมต่อ LINE ได้',
        isLoading: false,
      });
      return {
        success: false,
        message: response.message,
      };
    } catch (error) {
      console.error('LINE Login error:', error);
      set({
        error: 'เกิดข้อผิดพลาดในการเชื่อมต่อ LINE',
        isLoading: false,
      });
      return {
        success: false,
        message: 'เกิดข้อผิดพลาด กรุณาลองใหม่',
      };
    }
  },

  /**
   * Handle LINE Callback - จัดการ response จาก LINE OAuth
   */
  handleLineCallback: async (code: string, state: string, referralCode?: string) => {
    try {
      set({ isLoading: true, error: null });

      // ตรวจสอบ state เพื่อป้องกัน CSRF
      const savedState = get().lineLoginState;
      if (savedState && savedState !== state) {
        set({
          error: 'การยืนยันตัวตนไม่ถูกต้อง กรุณาลองใหม่',
          isLoading: false,
          lineLoginState: null,
        });
        return false;
      }

      const response = await apiLineLoginCallback(code, state, referralCode);

      if (response.success && response.data) {
        // บันทึก user ลง storage สำหรับใช้ offline
        await saveUserToStorage(response.data.user);

        set({
          user: response.data.user,
          token: response.data.token,
          isAuthenticated: true,
          isInitialized: true, // ⭐ ตั้งค่า initialized หลัง LINE login สำเร็จ
          isLoading: false,
          isOfflineMode: false,
          lineLoginState: null,
        });
        return true;
      }

      set({
        error: response.message || 'เข้าสู่ระบบด้วย LINE ไม่สำเร็จ',
        twoFactorRequired: response.code === TWO_FACTOR_REQUIRED,
        isLoading: false,
        lineLoginState: null,
      });
      return false;
    } catch (error) {
      console.error('LINE Callback error:', error);
      set({
        error: 'เกิดข้อผิดพลาดในการเข้าสู่ระบบด้วย LINE',
        isLoading: false,
        lineLoginState: null,
      });
      return false;
    }
  },

  /**
   * Login with Web - เข้าสู่ระบบผ่านเว็บ (PKCE - ปลอดภัยกว่า)
   *
   * Flow:
   * 1. สร้าง code_verifier
   * 2. ส่ง code_verifier ไป server → ได้ login_url
   * 3. เปิด login_url ใน browser
   * 4. User login ที่เว็บ
   * 5. เว็บ redirect กลับ app ด้วย auth_code
   * 6. App ส่ง auth_code + code_verifier → ได้ access_token
   */
  loginWithWeb: async (deviceId: string, deviceName: string, provider?: SocialProvider, referralCode?: string) => {
    try {
      set({ isLoading: true, error: null });

      // สร้าง code_verifier สำหรับ PKCE
      const codeVerifier = generateCodeVerifier();

      const response = await initWebAuth(deviceId, deviceName, codeVerifier, provider, referralCode);

      if (response.success && response.data) {
        // เก็บ code_verifier และ state ไว้สำหรับใช้ตอน exchange
        set({
          webAuthCodeVerifier: codeVerifier,
          webAuthState: response.data.state,
          webAuthLoginToken: response.data.login_token,
          isLoading: false,
        });
        // เก็บลงเครื่องด้วย — Android อาจฆ่าแอประหว่างผู้ใช้อยู่ใน Custom Tab (หน้า /auth อ่านคืนผ่าน handleWebAuthCallback)
        await savePendingWebAuth(codeVerifier, response.data.state);

        return {
          success: true,
          loginUrl: response.data.login_url,
        };
      }

      const initMessage = thaiMessageOr(response.message, 'ไม่สามารถเริ่มต้นการเข้าสู่ระบบได้ กรุณาลองใหม่อีกครั้ง');
      set({
        error: initMessage,
        isLoading: false,
      });
      return {
        success: false,
        message: initMessage,
      };
    } catch (error) {
      console.error('Web Login init error:', error);
      set({
        error: 'เกิดข้อผิดพลาดในการเข้าสู่ระบบ',
        isLoading: false,
      });
      return {
        success: false,
        message: 'เกิดข้อผิดพลาด กรุณาลองใหม่',
      };
    }
  },

  /**
   * Handle Web Auth Callback - จัดการ response จาก web login
   * เรียกหลังจากได้รับ auth_code จาก deep link callback
   */
  handleWebAuthCallback: async (authCode: string, state: string) => {
    try {
      set({ isLoading: true, error: null });

      // ตรวจสอบ state เพื่อป้องกัน CSRF
      let savedState = get().webAuthState;
      let codeVerifier = get().webAuthCodeVerifier;

      // แอปถูกปิดระหว่างอยู่ใน Custom Tab (หน่วยความจำหาย) หรือค่าในหน่วยความจำเป็นของอีกรอบ
      // → ใช้ค่าที่เก็บในเครื่อง (state ต้องตรง + ไม่เก่ากว่า 15 นาที)
      if (!codeVerifier || (savedState && savedState !== state)) {
        const pending = await loadPendingWebAuth(state);
        if (pending) {
          codeVerifier = pending.verifier;
          savedState = pending.state;
        }
      }
      // ใช้ครั้งเดียว — ลบทิ้งทุกกรณี (code แลกได้ครั้งเดียวอยู่แล้ว)
      await clearPendingWebAuth();

      if (!codeVerifier) {
        set({
          error: 'ข้อมูลการยืนยันตัวตนหายไป กรุณาลองใหม่',
          isLoading: false,
          webAuthCodeVerifier: null,
          webAuthState: null,
          webAuthLoginToken: null,
        });
        return false;
      }

      if (savedState && savedState !== state) {
        set({
          error: 'การยืนยันตัวตนไม่ถูกต้อง กรุณาลองใหม่',
          isLoading: false,
          webAuthCodeVerifier: null,
          webAuthState: null,
          webAuthLoginToken: null,
        });
        return false;
      }

      // Exchange auth_code for access_token
      const response = await exchangeWebAuthCode(authCode, codeVerifier, state);

      if (response.success && response.data) {
        // บันทึก user ลง storage สำหรับใช้ offline
        await saveUserToStorage(response.data.user);

        set({
          user: response.data.user,
          token: response.data.token,
          isAuthenticated: true,
          isInitialized: true, // ⭐ ตั้งค่า initialized หลัง Web Auth สำเร็จ
          isLoading: false,
          isOfflineMode: false,
          webAuthCodeVerifier: null,
          webAuthState: null,
          webAuthLoginToken: null,
        });
        // ข้อมูลผู้ใช้จากการแลก code เป็นชุดย่อ → ดึงโปรไฟล์เต็มตามหลัง (ไม่ขวางการเข้าแอป)
        get().refreshUser().catch(() => {});
        return true;
      }

      set({
        error: thaiMessageOr(response.message, 'เข้าสู่ระบบไม่สำเร็จ ลิงก์อาจหมดอายุ กรุณาลองใหม่อีกครั้ง'),
        isLoading: false,
        webAuthCodeVerifier: null,
        webAuthState: null,
        webAuthLoginToken: null,
      });
      return false;
    } catch (error) {
      console.error('Web Auth Callback error:', error);
      set({
        error: 'เกิดข้อผิดพลาดในการเข้าสู่ระบบ',
        isLoading: false,
        webAuthCodeVerifier: null,
        webAuthState: null,
        webAuthLoginToken: null,
      });
      return false;
    }
  },

  /**
   * Logout - ออกจากระบบ
   * ⚠️ จะไม่ลบ cached user เพื่อให้ดู profile offline ได้
   */
  logout: async () => {
    try {
      set({ isLoading: true });

      // CC-21: ส่ง push token + device_id ไปให้ server ถอด (แจ้งเตือนบัญชีเดิมจะไม่เด้งในเครื่องนี้อีก)
      const identity = await getPushIdentity();
      await apiLogout({ push_token: identity.token, device_id: identity.deviceId });
      await clearStoredPushToken();
      resetSellerCache();
      resetFreshMarketSellerCache();
      clearBannerCache();

      // ลบ token แต่เก็บ user data ไว้สำหรับ offline view
      set({
        user: null,
        token: null,
        isAuthenticated: false,
        isLoading: false,
        isOfflineMode: false,
      });
    } catch (error) {
      console.error('Logout error');
      // ล้างข้อมูลแม้จะ error
      set({
        user: null,
        token: null,
        isAuthenticated: false,
        isLoading: false,
      });
    }
  },

  clearSession: async (message?: string | null) => {
    set({
      user: null,
      token: null,
      isAuthenticated: false,
      isLoading: false,
      isOfflineMode: false,
      error: message || null,
    });
    try {
      await clearAuthToken();
      await clearStoredPushToken();
    } catch {
      // ล้างไม่สำเร็จก็ยังต้องออกจากระบบในแอป
    }
    resetSellerCache();
    resetFreshMarketSellerCache();
    clearBannerCache();
  },

  /**
   * Refresh User - ดึงข้อมูล user ใหม่
   */
  refreshUser: async () => {
    try {
      const isOnline = await Network.checkNetworkStatus();

      if (!isOnline) {
        // Offline - ใช้ cached user
        const cachedUser = await loadUserFromStorage();
        if (cachedUser) {
          set({ user: cachedUser, isOfflineMode: true });
        }
        return;
      }

      const user = await getCurrentUser();
      if (user) {
        await saveUserToStorage(user);
        set({ user, isOfflineMode: false });
      }
    } catch (error) {
      console.error('Refresh user error:', error);
      // ถ้า error ลองใช้ cached user
      const cachedUser = await loadUserFromStorage();
      if (cachedUser) {
        set({ user: cachedUser, isOfflineMode: true });
      }
    }
  },

  /**
   * Update User - อัพเดทข้อมูล user ใน state และ storage
   */
  updateUser: (updatedUser: Partial<User>) => {
    const currentUser = get().user;
    if (currentUser) {
      const newUser = { ...currentUser, ...updatedUser };
      set({ user: newUser });
      saveUserToStorage(newUser);
    }
  },

  /**
   * Clear Error
   */
  clearError: () => {
    set({ error: null });
  },
}));

// F-platform: บัญชีถูกระงับ (403 ACCOUNT_SUSPENDED จาก API ใดก็ได้) → ออกจากระบบในเครื่อง + แสดงข้อความบนหน้า login
setAuthExpiredHandler(() =>
  useAuthStore.getState().clearSession('เซสชันหมดอายุ กรุณาเข้าสู่ระบบใหม่อีกครั้ง')
);

setAccountSuspendedHandler((message) => {
  const { isAuthenticated, clearSession } = useAuthStore.getState();
  if (isAuthenticated) {
    clearSession(message).catch(() => {});
  } else {
    useAuthStore.setState({ error: message });
  }
});
