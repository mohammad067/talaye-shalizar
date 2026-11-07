"use client";

import React from "react";
import { Heart } from "lucide-react";
import { useRouter } from "next/navigation";
import { useCatalogStore } from "@/features/product-catalog/store";
import { useAuthGuard } from "@/features/auth/useAuthGuard";
import { AnimatePresence, motion } from "framer-motion";

export const WishlistButton: React.FC = () => {
  const router = useRouter();
  const requireAuth = useAuthGuard();
  const totalCount = useCatalogStore((state) => state.wishlist.length);

  return (
    <motion.button
      onClick={async () => {
        if (await requireAuth("/wishlist")) router.push("/wishlist");
      }}
      whileTap={{ scale: 0.9 }}
      className="relative p-2.5 rounded-full hover:bg-white text-foreground/80 hover:text-red-500"
      aria-label="علاقه‌مندی"
    >
      <Heart className={`w-5 h-5 ${totalCount > 0 ? "text-red-500 fill-red-500" : ""}`} />
      <AnimatePresence initial={false}>
        {totalCount > 0 && (
          <motion.span
            key={totalCount}
            initial={{ opacity: 0, scale: 0.5 }}
            animate={{ opacity: 1, scale: 1 }}
            exit={{ opacity: 0, scale: 0.5 }}
            transition={{ type: "spring", stiffness: 440, damping: 24 }}
            className="absolute -top-1 -right-1 min-w-5 h-5 px-1 rounded-full bg-primary text-[10px] text-white flex items-center justify-center"
          >
            {totalCount.toLocaleString("fa-IR")}
          </motion.span>
        )}
      </AnimatePresence>
    </motion.button>
  );
};

WishlistButton.displayName = "WishlistButton";
