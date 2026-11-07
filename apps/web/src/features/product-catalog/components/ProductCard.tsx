"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import Image from "next/image";
import { Heart } from "lucide-react";
import { Product } from "../types";
import { useCatalogStore } from "../store";
import { useAuthGuard } from "@/features/auth/useAuthGuard";
import { AnimatePresence, motion } from "framer-motion";

export const ProductCard: React.FC<{ product: Product }> = ({ product }) => {
  const { wishlist, toggleWishlist } = useCatalogStore();
  const requireAuth = useAuthGuard();
  const [mounted, setMounted] = useState(false);

  useEffect(() => {
    const t = setTimeout(() => setMounted(true), 0);
    return () => clearTimeout(t);
  }, []);

  const finalPrice = product.discountPercent
    ? product.price * (1 - product.discountPercent / 100)
    : product.price;
  const isWishlisted = mounted && wishlist.includes(product.id);

  return (
    <motion.article
      layout="position"
      initial={{ opacity: 0, y: 18 }}
      whileInView={{ opacity: 1, y: 0 }}
      exit={{ opacity: 0, scale: 0.97 }}
      whileHover={{ y: -6 }}
      viewport={{ once: true, amount: 0.12 }}
      transition={{ duration: 0.38, ease: [0.16, 1, 0.3, 1], layout: { duration: 0.3 } }}
      className="group relative min-w-0 w-full text-right bg-white border border-[#E5E2DA] rounded-2xl overflow-hidden transition-[box-shadow,border-color] duration-300 hover:border-primary/20 hover:shadow-[0_16px_38px_rgba(30,37,34,0.10)]"
    >
      <Link href={`/products/${product.slug}`} className="block">
        <div className="relative aspect-square bg-[#EFE8DC]">
          <Image src={product.imageUrl} alt={product.name} fill sizes="(max-width: 1024px) 50vw, 25vw" className="object-cover transition-transform duration-500 ease-out group-hover:scale-[1.035]" />
          {product.discountPercent ? (
            <span className="absolute top-2 right-2 text-[10px] bg-[#C45C26] text-white rounded-md px-1.5 py-0.5">
              {product.discountPercent.toLocaleString("fa-IR")}٪
            </span>
          ) : null}
        </div>
        <div className="p-3 space-y-1">
          <h3 className="font-bold text-[13px] md:text-sm leading-6 line-clamp-2 min-h-[3rem]">{product.name}</h3>
          <p className="text-[11px] text-muted-foreground line-clamp-1">{product.summary}</p>
          <p className="text-sm md:text-base font-bold text-[#1E2522] pt-1">
            {finalPrice.toLocaleString("fa-IR")} تومان
          </p>
        </div>
      </Link>
      <motion.button
        type="button"
        onClick={async () => {
          if (!await requireAuth(`/products/${product.slug}`)) return;
          toggleWishlist(product.id);
        }}
        whileTap={{ scale: 0.82 }}
        className="absolute top-2 left-2 w-9 h-9 rounded-full bg-white/95 shadow-sm flex items-center justify-center transition-colors duration-200 hover:bg-white"
        aria-label={isWishlisted ? "حذف از علاقه‌مندی" : "افزودن به علاقه‌مندی"}
        aria-pressed={isWishlisted}
      >
        <AnimatePresence mode="wait" initial={false}>
          <motion.span
            key={isWishlisted ? "saved" : "idle"}
            initial={{ opacity: 0, scale: 0.55 }}
            animate={{ opacity: 1, scale: 1 }}
            exit={{ opacity: 0, scale: 0.55 }}
            transition={{ duration: 0.18 }}
          >
            <Heart className={`w-4 h-4 ${isWishlisted ? "fill-red-500 text-red-500" : "text-[#1E2522]"}`} />
          </motion.span>
        </AnimatePresence>
      </motion.button>
    </motion.article>
  );
};

ProductCard.displayName = "ProductCard";
