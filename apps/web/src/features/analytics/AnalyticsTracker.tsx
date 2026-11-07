"use client";

import { useEffect, useRef } from "react";
import { usePathname } from "next/navigation";
import { flushAnalyticsEvents, trackAnalyticsEvent } from "./client";

interface ClickHistory {
  times: number[];
  lastReported: number;
}

const clickHistory = new Map<string, ClickHistory>();

function isDevelopmentRuntimeNoise(message: string): boolean {
  if (process.env.NODE_ENV !== "development") return false;

  return message.includes("__webpack_modules__") || message.includes("module factory is not available");
}

function targetDetails(target: EventTarget | null): { key: string; label: string } | null {
  if (!(target instanceof Element)) return null;
  const element = target.closest("button, a, [role='button']");
  if (!(element instanceof HTMLElement)) return null;

  const classes = [...element.classList].slice(0, 3).join(".");
  const key = `${element.tagName.toLowerCase()}.${classes}:${element.getAttribute("aria-label") ?? ""}`;
  const label = (element.getAttribute("aria-label") || element.textContent || element.tagName)
    .replace(/\s+/g, " ")
    .trim()
    .slice(0, 200);

  return { key, label };
}

export function AnalyticsTracker() {
  const pathname = usePathname();
  const lastPath = useRef<string | null>(null);

  useEffect(() => {
    if (!pathname || lastPath.current === pathname) return;
    lastPath.current = pathname;
    trackAnalyticsEvent("page_view");
  }, [pathname]);

  useEffect(() => {
    const onError = (event: ErrorEvent) => {
      if (isDevelopmentRuntimeNoise(event.message)) return;
      trackAnalyticsEvent("javascript_error", {
        errorMessage: event.message || "Unknown browser error",
      });
    };
    const onUnhandledRejection = (event: PromiseRejectionEvent) => {
      const message = event.reason instanceof Error ? event.reason.message : String(event.reason ?? "Unhandled promise rejection");
      if (isDevelopmentRuntimeNoise(message)) return;
      trackAnalyticsEvent("javascript_error", { errorMessage: message.slice(0, 1000) });
    };
    const onClick = (event: MouseEvent) => {
      const details = targetDetails(event.target);
      if (!details) return;

      const now = Date.now();
      if (clickHistory.size > 100) {
        for (const [key, value] of clickHistory) {
          if ((value.times.at(-1) ?? 0) < now - 10_000) clickHistory.delete(key);
        }
      }
      const history = clickHistory.get(details.key) ?? { times: [], lastReported: 0 };
      history.times = [...history.times.filter((time) => now - time <= 1500), now];

      if (history.times.length >= 4 && now - history.lastReported > 5000) {
        history.lastReported = now;
        history.times = [];
        const documentWidth = Math.max(document.documentElement.scrollWidth, 1);
        const documentHeight = Math.max(document.documentElement.scrollHeight, 1);
        trackAnalyticsEvent("rage_click", {
          elementLabel: details.label,
          clickCount: 4,
          xPercent: Math.round(((event.pageX / documentWidth) * 100) * 10) / 10,
          yPercent: Math.round(((event.pageY / documentHeight) * 100) * 10) / 10,
          viewportWidth: window.innerWidth,
          viewportHeight: window.innerHeight,
        });
      }

      clickHistory.set(details.key, history);
    };
    const onVisibilityChange = () => {
      if (document.visibilityState === "hidden") void flushAnalyticsEvents();
    };

    window.addEventListener("error", onError);
    window.addEventListener("unhandledrejection", onUnhandledRejection);
    document.addEventListener("click", onClick, true);
    document.addEventListener("visibilitychange", onVisibilityChange);

    return () => {
      window.removeEventListener("error", onError);
      window.removeEventListener("unhandledrejection", onUnhandledRejection);
      document.removeEventListener("click", onClick, true);
      document.removeEventListener("visibilitychange", onVisibilityChange);
      void flushAnalyticsEvents();
    };
  }, []);

  return null;
}
