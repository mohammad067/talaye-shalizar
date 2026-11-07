"use client";

import { useEffect } from "react";
import { trackAnalyticsEvent } from "./client";

export function NotFoundTracker() {
  useEffect(() => {
    trackAnalyticsEvent("page_not_found");
  }, []);

  return null;
}
