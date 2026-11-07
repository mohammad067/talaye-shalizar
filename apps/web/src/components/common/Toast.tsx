"use client";

import React, { useEffect } from "react";
import { useCatalogStore } from "@/features/product-catalog/store";
import { AnimatePresence, motion } from "framer-motion";

export const Toast: React.FC = () => {
  const toast = useCatalogStore((s) => s.toast);
  const clearToast = useCatalogStore((s) => s.clearToast);

  useEffect(() => {
    if (!toast) return;
    const t = setTimeout(clearToast, 2800);
    return () => clearTimeout(t);
  }, [toast, clearToast]);

  return (
    <div className="pointer-events-none fixed bottom-6 left-1/2 z-[90] -translate-x-1/2">
      <AnimatePresence>
        {toast && (
          <motion.div
            key={toast}
            role="status"
            aria-live="polite"
            initial={{ opacity: 0, y: 12, scale: 0.96 }}
            animate={{ opacity: 1, y: 0, scale: 1 }}
            exit={{ opacity: 0, y: 8, scale: 0.98 }}
            transition={{ duration: 0.24, ease: [0.16, 1, 0.3, 1] }}
            className="whitespace-nowrap rounded-full bg-[#1E2522] text-white text-sm px-5 py-3 shadow-lg"
          >
            {toast}
          </motion.div>
        )}
      </AnimatePresence>
    </div>
  );
};
