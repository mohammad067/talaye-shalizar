export type AnalyticsEventType =
  | "page_view"
  | "product_view"
  | "search"
  | "add_to_wishlist"
  | "remove_from_wishlist"
  | "add_to_cart"
  | "remove_from_cart"
  | "checkout_started"
  | "checkout_failed"
  | "order_created"
  | "payment_success"
  | "page_not_found"
  | "javascript_error"
  | "rage_click";

export interface AnalyticsProperties {
  subjectType?: string;
  subjectId?: string;
  searchQuery?: string;
  resultCount?: number;
  elementLabel?: string;
  errorMessage?: string;
  clickCount?: number;
  xPercent?: number;
  yPercent?: number;
  viewportWidth?: number;
  viewportHeight?: number;
}

interface BufferedEvent {
  id: string;
  type: AnalyticsEventType;
  occurredAt: string;
  path: string;
  properties?: AnalyticsProperties;
}

interface SessionState {
  id: string;
  lastActivity: number;
  referrer: string;
}

const VISITOR_KEY = "talaye_analytics_visitor";
const SESSION_KEY = "talaye_analytics_session";
const SESSION_TIMEOUT = 30 * 60 * 1000;
const MAX_BUFFER_SIZE = 50;

let buffer: BufferedEvent[] = [];
let flushTimer: ReturnType<typeof setTimeout> | null = null;
let sending = false;
let retryDelay = 1500;

function analyticsAllowed(): boolean {
  if (typeof window === "undefined") return false;
  const privacyNavigator = navigator as Navigator & { globalPrivacyControl?: boolean };
  return navigator.doNotTrack !== "1" && privacyNavigator.globalPrivacyControl !== true;
}

function uuid(): string {
  return crypto.randomUUID();
}

function readVisitorId(): string {
  const existing = localStorage.getItem(VISITOR_KEY);
  if (existing && /^[0-9a-f-]{36}$/i.test(existing)) return existing;

  const created = uuid();
  localStorage.setItem(VISITOR_KEY, created);
  return created;
}

function readSession(): SessionState {
  const now = Date.now();

  try {
    const parsed = JSON.parse(sessionStorage.getItem(SESSION_KEY) ?? "null") as Partial<SessionState> | null;
    if (parsed?.id && typeof parsed.lastActivity === "number" && now - parsed.lastActivity < SESSION_TIMEOUT) {
      const session = { id: parsed.id, lastActivity: now, referrer: parsed.referrer ?? "" };
      sessionStorage.setItem(SESSION_KEY, JSON.stringify(session));
      return session;
    }
  } catch {
    sessionStorage.removeItem(SESSION_KEY);
  }

  const session = { id: uuid(), lastActivity: now, referrer: document.referrer.slice(0, 2048) };
  sessionStorage.setItem(SESSION_KEY, JSON.stringify(session));
  return session;
}

function currentPath(): string {
  return `${window.location.pathname || "/"}`.slice(0, 500);
}

function scheduleFlush(delay = 1500): void {
  if (flushTimer !== null) return;
  flushTimer = setTimeout(() => {
    flushTimer = null;
    void flushAnalyticsEvents();
  }, delay);
}

export function trackAnalyticsEvent(type: AnalyticsEventType, properties?: AnalyticsProperties): void {
  if (!analyticsAllowed()) return;

  buffer.push({
    id: uuid(),
    type,
    occurredAt: new Date().toISOString(),
    path: currentPath(),
    ...(properties ? { properties } : {}),
  });

  if (buffer.length >= 10) {
    void flushAnalyticsEvents();
  } else {
    scheduleFlush();
  }
}

export async function flushAnalyticsEvents(): Promise<void> {
  if (!analyticsAllowed() || sending || buffer.length === 0) return;

  sending = true;
  const events = buffer.splice(0, 25);
  const session = readSession();

  try {
    const response = await fetch("/api/analytics", {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify({
        visitorId: readVisitorId(),
        sessionId: session.id,
        referrer: session.referrer,
        events,
      }),
      credentials: "omit",
      keepalive: true,
    });

    if (!response.ok && response.status >= 500) {
      buffer = [...events, ...buffer].slice(0, MAX_BUFFER_SIZE);
      retryDelay = Math.min(retryDelay * 2, 60_000);
    } else {
      retryDelay = 1500;
    }
  } catch {
    buffer = [...events, ...buffer].slice(0, MAX_BUFFER_SIZE);
    retryDelay = Math.min(retryDelay * 2, 60_000);
  } finally {
    sending = false;
    if (buffer.length > 0) scheduleFlush(retryDelay);
  }
}
