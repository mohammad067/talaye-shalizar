"use client";

import React, { useEffect, useMemo, useState } from "react";
import Link from "next/link";
import Image from "next/image";
import { MapPin, ShoppingBag, Check, Heart, Minus, Plus } from "lucide-react";
import { Typography } from "@/components/ui/Typography";
import { Button } from "@/components/ui/Button";
import { Badge } from "@/components/ui/Badge";
import { Product } from "../types";
import { useCatalogStore } from "../store";
import { ProductCard } from "./ProductCard";
import { useAuthGuard } from "@/features/auth/useAuthGuard";
import { trackAnalyticsEvent } from "@/features/analytics/client";
import { AnimatePresence, motion } from "framer-motion";

const EXTRA_SHOTS = [
  "https://images.unsplash.com/photo-1500382017468-9049fed747ef?auto=format&fit=crop&w=1200&q=80",
  "https://images.unsplash.com/photo-1586201375761-83865001e31c?auto=format&fit=crop&w=1200&q=80",
];

const FAQS = [
  { q: "این برنج مخلوط است؟", a: "خیر؛ نوع برنج و محل کشت هر محصول در بخش مشخصات نوشته شده است." },
  { q: "سال برداشت را از کجا ببینم؟", a: "سال برداشت در مشخصات محصول و روی بسته‌بندی درج می‌شود." },
  { q: "هزینه ارسال چگونه محاسبه می‌شود؟", a: "هزینه ارسال بر اساس وزن کل سفارش و شهر مقصد محاسبه می‌شود." },
  { q: "اگر از کیفیت پخت راضی نبودم چه کنم؟", a: "با پشتیبانی تماس بگیرید تا سفارش و نتیجه پخت بررسی شود." },
];

export const ProductDetailContent: React.FC<{ product: Product; products: Product[] }> = ({ product, products }) => {
  const { wishlist, toggleWishlist, addToCart } = useCatalogStore();
  const requireAuth = useAuthGuard();
  const [added, setAdded] = useState(false);
  const [qty, setQty] = useState(1);
  const [shot, setShot] = useState(0);
  const [openFaq, setOpenFaq] = useState<number | null>(0);
  const [activeId, setActiveId] = useState(product.id);

  const weights = useMemo(
    () => products.filter((p) => p.variety === product.variety && p.region === product.region),
    [product, products]
  );
  const active = weights.find((p) => p.id === activeId) || product;
  const gallery = [active.imageUrl, ...EXTRA_SHOTS.filter((url) => url !== active.imageUrl)];
  const price = active.discountPercent ? active.price * (1 - active.discountPercent / 100) : active.price;
  const related = products.filter((p) => p.id !== product.id && p.variety !== product.variety && p.province === product.province).slice(0, 4);

  useEffect(() => {
    trackAnalyticsEvent("product_view", {
      subjectType: "product",
      subjectId: active.id,
    });
  }, [active.id]);

  useEffect(() => {
    if (!added) return;
    const timeout = window.setTimeout(() => setAdded(false), 1800);
    return () => window.clearTimeout(timeout);
  }, [added]);

  const selectWeight = (id: string) => {
    setActiveId(id);
    setAdded(false);
    setQty(1);
    setShot(0);
  };

  return (
    <div className="max-w-7xl mx-auto w-full px-4 md:px-8 py-8 text-right">
      <nav className="text-xs text-muted-foreground flex items-center gap-2 mb-8 flex-wrap">
        <Link href="/" className="hover:text-primary">خانه</Link>
        <span>/</span>
        <Link href="/products" className="hover:text-primary">فروشگاه</Link>
        <span>/</span>
        <Link href={`/products?variety=${encodeURIComponent(product.variety)}`} className="hover:text-primary">{product.variety}</Link>
        <span>/</span>
        <span className="text-foreground">{product.name}</span>
      </nav>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-10 items-start">
        <div>
          <div className="relative h-[380px] md:h-[500px] rounded-3xl overflow-hidden bg-[#EFE8DC] border border-[#E5E2DA]">
            <AnimatePresence initial={false}>
              <motion.div
                key={gallery[shot]}
                initial={{ opacity: 0, scale: 1.015 }}
                animate={{ opacity: 1, scale: 1 }}
                exit={{ opacity: 0 }}
                transition={{ duration: 0.32, ease: [0.16, 1, 0.3, 1] }}
                className="absolute inset-0"
              >
                <Image src={gallery[shot]} alt={active.name} fill priority sizes="(max-width: 1024px) 100vw, 50vw" className="object-cover" />
              </motion.div>
            </AnimatePresence>
            {active.discountPercent ? (
              <Badge variant="warning" className="absolute top-4 right-4">{active.discountPercent.toLocaleString("fa-IR")} ٪</Badge>
            ) : null}
            <Badge variant={active.inStock ? "success" : "warning"} className="absolute top-4 left-4">
              {active.inStock ? "موجود" : "ناموجود"}
            </Badge>
          </div>
          <div className="flex gap-2 mt-3 justify-start">
            {gallery.map((url, i) => (
              <motion.button key={url} type="button" onClick={() => setShot(i)} whileTap={{ scale: 0.94 }} className={`relative h-20 w-20 overflow-hidden rounded-xl border transition-[border-color,box-shadow] duration-200 ${shot === i ? "border-primary shadow-[0_0_0_2px_rgba(47,93,80,0.12)]" : "border-[#E5E2DA]"}`}>
                <Image src={url} alt="" fill sizes="80px" className="object-cover" />
              </motion.button>
            ))}
          </div>
        </div>

        <div className="flex flex-col gap-4">
          <p className="text-xs text-muted-foreground flex items-center gap-1">
            <MapPin className="w-3.5 h-3.5" /> {active.province}، {active.region}
          </p>
          <Typography variant="serif-title" className="text-3xl md:text-4xl font-bold leading-tight">{active.name}</Typography>
          <p className="text-sm text-muted-foreground">{active.summary}</p>
          <motion.button type="button" whileTap={{ scale: 0.94 }} onClick={async () => {
            if (!await requireAuth(`/products/${active.slug}`)) return;
            toggleWishlist(active.id);
          }} className="flex items-center gap-1.5 text-xs text-muted-foreground w-fit">
            <Heart className={`w-4 h-4 ${wishlist.includes(active.id) ? "text-red-500 fill-red-500" : ""}`} /> علاقه‌مندی
          </motion.button>

          <div>
            <p className="text-xs font-semibold mb-2">وزن / بسته‌بندی</p>
            <div className="flex gap-2 flex-wrap" role="listbox" aria-label="انتخاب وزن">
              {(weights.length > 1 ? weights : [active]).map((w) => (
                <button
                  key={w.id}
                  type="button"
                  role="option"
                  aria-selected={w.id === active.id}
                  onClick={() => selectWeight(w.id)}
                  className={`text-sm rounded-full border px-4 py-2 ${w.id === active.id ? "bg-primary text-white border-primary" : "bg-white border-[#E5E2DA]"}`}
                >
                  {w.weight}
                </button>
              ))}
            </div>
          </div>

          <div>
            <p className="text-xs text-muted-foreground mb-1">قیمت</p>
            <div className="flex items-baseline gap-3">
              <span className="text-2xl font-bold text-primary">{price.toLocaleString("fa-IR")} تومان</span>
              {active.discountPercent ? (
                <span className="text-sm line-through text-muted-foreground">{active.price.toLocaleString("fa-IR")}</span>
              ) : null}
            </div>
          </div>

          <div>
            <p className="text-xs text-muted-foreground mb-2">تعداد</p>
            <div className="inline-flex items-center gap-3 border border-[#E5E2DA] rounded-full px-3 py-2 bg-white">
              <button type="button" aria-label="افزایش" onClick={() => setQty((n) => n + 1)}><Plus className="w-4 h-4" /></button>
              <span className="w-8 text-center">{qty.toLocaleString("fa-IR")}</span>
              <button type="button" aria-label="کاهش" onClick={() => setQty((n) => Math.max(1, n - 1))}><Minus className="w-4 h-4" /></button>
            </div>
          </div>

          <Button
            variant="primary"
            size="lg"
            disabled={!active.inStock}
            className="w-full md:w-auto"
            onClick={() => {
              trackAnalyticsEvent("add_to_cart", {
                subjectType: "product_variant",
                subjectId: active.variantId,
              });
              for (let i = 0; i < qty; i += 1) {
                addToCart({ id: active.id, variantId: active.variantId, name: active.name, price, weight: active.weight, imageChar: active.imageChar });
              }
              setAdded(true);
            }}
          >
            <AnimatePresence mode="wait" initial={false}>
              <motion.span
                key={!active.inStock ? "unavailable" : added ? "added" : "ready"}
                initial={{ opacity: 0, scale: 0.88, y: 4 }}
                animate={{ opacity: 1, scale: 1, y: 0 }}
                exit={{ opacity: 0, scale: 0.92, y: -3 }}
                transition={{ duration: 0.18 }}
                className="inline-flex items-center gap-2"
              >
                {active.inStock ? (added ? <><Check className="w-4 h-4" /> اضافه شد</> : <><ShoppingBag className="w-4 h-4" /> افزودن به سبد</>) : "این محصول ناموجود است"}
              </motion.span>
            </AnimatePresence>
          </Button>
        </div>
      </div>

      <section className="mt-14 space-y-4 text-sm leading-8 text-[#3A4540]">
        <h2 className="text-xl font-bold text-foreground">توضیحات محصول</h2>
        <p>{active.description} {active.summary}</p>
        <p>برنج {active.variety}، کشت {active.region} و برداشت سال {active.harvestYear}.</p>
      </section>

      <section className="mt-10">
        <h2 className="text-xl font-bold mb-4">جدول مشخصات محصول</h2>
        <div className="overflow-hidden rounded-2xl border border-[#E5E2DA] bg-white">
          {[
            ["نوع برنج", active.variety],
            ["محل کشت", `${active.province}، ${active.region}`],
            ["سال برداشت", active.harvestYear],
            ["وزن بسته", active.weight],
            ["وضعیت", active.inStock ? "موجود" : "ناموجود"],
            ["امتیاز عطر", `${active.aromaScore.toLocaleString("fa-IR")} از ۵`],
          ].map(([k, v]) => (
            <div key={k} className="grid grid-cols-2 border-b border-[#E5E2DA] last:border-0 text-sm">
              <div className="p-3 bg-[#F8F6F2] font-semibold">{k}</div>
              <div className="p-3">{v}</div>
            </div>
          ))}
        </div>
      </section>

      <section className="mt-10">
        <h2 className="text-xl font-bold mb-4">پرسش‌های متداول</h2>
        <div className="space-y-2">
          {FAQS.map((item, i) => (
            <button key={item.q} type="button" onClick={() => setOpenFaq(openFaq === i ? null : i)} className="w-full text-right bg-white border border-[#E5E2DA] rounded-2xl px-4 py-3">
              <p className="font-semibold text-sm">{item.q}</p>
              <AnimatePresence initial={false}>
                {openFaq === i && (
                  <motion.p
                    initial={{ opacity: 0, height: 0 }}
                    animate={{ opacity: 1, height: "auto" }}
                    exit={{ opacity: 0, height: 0 }}
                    transition={{ duration: 0.25, ease: [0.16, 1, 0.3, 1] }}
                    className="overflow-hidden text-sm text-muted-foreground mt-2 leading-7"
                  >
                    {item.a}
                  </motion.p>
                )}
              </AnimatePresence>
            </button>
          ))}
        </div>
      </section>

      {related.length > 0 && (
        <section className="mt-14">
          <h2 className="text-xl font-bold mb-6">محصولات مرتبط</h2>
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            {related.map((p) => (
              <ProductCard key={p.id} product={p} />
            ))}
          </div>
        </section>
      )}
    </div>
  );
};

ProductDetailContent.displayName = "ProductDetailContent";
