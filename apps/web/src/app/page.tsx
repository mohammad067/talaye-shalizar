import React from "react";
import Link from "next/link";
import Image from "next/image";
import { MainLayout } from "@/components/layout/MainLayout";
import { Typography } from "@/components/ui/Typography";
import { Button } from "@/components/ui/Button";
import { Badge } from "@/components/ui/Badge";
import { ProductCard } from "@/features/product-catalog/components/ProductCard";
import type { Product } from "@/features/product-catalog/types";
import { getProducts } from "@/lib/server/catalog";
import { Award, ShieldCheck, Truck, Headphones, MapPin } from "lucide-react";
import { Reveal } from "@/components/motion/Reveal";

const CATEGORIES = [
  { name: "هاشمی", hint: "آستانه و لاهیجان", href: "/products?variety=هاشمی", img: "https://images.unsplash.com/photo-1586201375761-83865001e31c?auto=format&fit=crop&w=600&q=80" },
  { name: "طارم", hint: "فریدونکنار", href: "/products?variety=طارم", img: "https://images.unsplash.com/photo-1500382017468-9049fed747ef?auto=format&fit=crop&w=600&q=80" },
  { name: "دم‌سیاه", hint: "کیاشهر", href: "/products?variety=دم‌سیاه", img: "https://images.unsplash.com/photo-1516684669134-de6f7c473a2a?auto=format&fit=crop&w=600&q=80" },
  { name: "صدری", hint: "رودسر", href: "/products?variety=صدری", img: "https://images.unsplash.com/photo-1604908176997-125f25cc6f3d?auto=format&fit=crop&w=600&q=80" },
  { name: "فجر", hint: "رشت", href: "/products?variety=فجر", img: "https://images.unsplash.com/photo-1464226184884-fa280b87c399?auto=format&fit=crop&w=600&q=80" },
  { name: "شیرودی", hint: "تالش", href: "/products?variety=شیرودی", img: "https://images.unsplash.com/photo-1536304993881-ff6e9eefa2a6?auto=format&fit=crop&w=600&q=80" },
];

const TRUST = [
  { icon: Award, title: "اطلاعات روشن محصول", desc: "نوع برنج، محل کشت و سال برداشت" },
  { icon: ShieldCheck, title: "پیگیری کیفیت", desc: "اگر از کیفیت پخت راضی نبودید، پاسخ‌گو هستیم" },
  { icon: Truck, title: "هزینه ارسال مشخص", desc: "بر اساس وزن سفارش و شهر مقصد" },
  { icon: Headphones, title: "پشتیبانی سفارش", desc: "از ثبت سفارش تا زمان تحویل کنار شما هستیم" },
];

function SectionHead({ title, href, linkLabel }: { title: string; href?: string; linkLabel?: string }) {
  return (
    <div className="flex items-end justify-between gap-4 mb-6" dir="rtl">
      <Typography variant="serif-title" className="text-xl md:text-3xl font-bold text-right">{title}</Typography>
      {href && linkLabel ? (
        <Link href={href} className="text-xs md:text-sm text-primary shrink-0">{linkLabel}</Link>
      ) : null}
    </div>
  );
}

function Rail({ title, href, products }: { title: string; href: string; products: Product[] }) {
  if (products.length === 0) return null;
  return (
    <section className="w-full max-w-7xl mx-auto px-4 py-8 md:py-12" dir="rtl">
      <Reveal>
        <SectionHead title={title} href={href} linkLabel="مشاهده همه" />
      </Reveal>
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 md:gap-6">
        {products.slice(0, 4).map((p) => (
          <ProductCard key={p.id} product={p} />
        ))}
      </div>
    </section>
  );
}

export default async function HomePage() {
  const products = await getProducts();
  const bestsellers = [...products].filter((p) => p.inStock).sort((a, b) => b.rating - a.rating || b.reviewsCount - a.reviewsCount);
  const sale = products.filter((p) => p.discountPercent && p.discountPercent > 0);
  const gilan = products.filter((p) => p.province === "گیلان" && p.inStock);
  const mazandaran = products.filter((p) => p.province === "مازندران");

  return (
    <MainLayout>
      <section className="relative min-h-[68vh] flex items-center justify-center overflow-hidden px-4 py-20 text-center">
        <Reveal direction="none" scaleFrom={1.04} className="absolute inset-0 z-0" amount={0}>
          <Image src="/hero-bg.avif" alt="شالیزار شمال ایران" fill priority sizes="100vw" className="object-cover" />
          <div className="absolute inset-0 bg-black/40" />
        </Reveal>
        <div className="relative z-10 max-w-3xl mx-auto flex flex-col items-center gap-5">
          <Reveal delay={0.05} distance={14}>
            <Badge variant="primary" className="px-4 py-2 bg-white/90 text-primary">منتخب گیلان و مازندران</Badge>
          </Reveal>
          <Reveal delay={0.13} distance={20}>
            <Typography variant="h1" className="text-4xl md:text-6xl font-bold text-white leading-tight">برنج اصیل شمال</Typography>
          </Reveal>
          <Reveal delay={0.21} distance={20}>
            <p className="text-slate-100 text-base md:text-lg max-w-xl">هاشمی، طارم، صدری و دم‌سیاه؛ با محل کشت و سال برداشت مشخص.</p>
          </Reveal>
          <Reveal delay={0.29} distance={18}>
            <div className="flex flex-wrap gap-3 justify-center">
              <Link href="/products"><Button variant="primary" size="lg">مشاهده محصولات</Button></Link>
              <a href="#categories"><Button variant="outline" size="lg" className="border-white/50 text-white hover:bg-white/10">خرید بر اساس نوع</Button></a>
            </div>
          </Reveal>
        </div>
      </section>

      <section id="categories" className="w-full max-w-7xl mx-auto px-4 py-12" dir="rtl">
        <Reveal>
          <SectionHead title="خرید بر اساس نوع برنج" href="/products" linkLabel="همه محصولات" />
        </Reveal>
        <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 md:gap-4">
          {CATEGORIES.map((c, index) => (
            <Reveal key={c.name} delay={index * 0.055} distance={16} className="h-full">
              <Link href={c.href} className="group block h-full rounded-2xl overflow-hidden border border-[#E5E2DA] bg-white text-right transition-[transform,box-shadow,border-color] duration-300 hover:-translate-y-1 hover:border-primary/25 hover:shadow-[0_14px_32px_rgba(30,37,34,0.09)]">
                <div className="relative h-24 overflow-hidden md:h-28">
                  <Image src={c.img} alt={c.name} fill sizes="(max-width: 768px) 50vw, 17vw" className="object-cover transition-transform duration-500 ease-out group-hover:scale-[1.04]" />
                </div>
                <div className="p-2 md:p-3 text-right">
                  <p className="font-bold text-sm">{c.name}</p>
                  <p className="text-[11px] text-muted-foreground">{c.hint}</p>
                </div>
              </Link>
            </Reveal>
          ))}
        </div>
      </section>

      <section className="bg-[#F3EEE4] py-8" dir="rtl">
        <div className="max-w-7xl mx-auto px-4 grid grid-cols-2 lg:grid-cols-4 gap-3 md:gap-4">
          {TRUST.map((item, index) => (
            <Reveal key={item.title} delay={index * 0.065} distance={14} className="h-full">
              <div className="h-full bg-white rounded-2xl p-3 md:p-4 text-right border border-[#E5E2DA] transition-[transform,box-shadow] duration-300 hover:-translate-y-1 hover:shadow-[0_12px_28px_rgba(30,37,34,0.07)]">
                <item.icon className="w-5 h-5 text-primary mb-2" />
                <p className="font-bold text-sm">{item.title}</p>
                <p className="text-[11px] text-muted-foreground">{item.desc}</p>
              </div>
            </Reveal>
          ))}
        </div>
      </section>

      <Rail title="پرفروش‌ترین‌ها" href="/products" products={bestsellers} />
      <Rail title="فروش ویژه و تخفیف‌دار" href="/products" products={sale} />
      <Rail title="برنج گیلان" href="/products?province=گیلان" products={gilan} />
      <Rail title="برنج مازندران" href="/products?province=مازندران" products={mazandaran} />

      <section id="story" className="w-full max-w-7xl mx-auto px-4 py-16 grid grid-cols-1 lg:grid-cols-2 gap-10 items-center" dir="rtl">
        <Reveal direction="right" className="order-1">
          <div className="text-right space-y-4">
            <p className="text-xs text-muted-foreground flex items-center gap-1 justify-start"><MapPin className="w-3 h-3" /> آستانه اشرفیه</p>
            <Typography variant="serif-title" className="text-3xl font-bold">از شمال تا سفره شما</Typography>
            <p className="text-muted-foreground text-sm leading-relaxed">هر محصول با نام نوع برنج، محل کشت و سال برداشت معرفی می‌شود تا با اطلاعات روشن‌تری انتخاب کنید.</p>
          </div>
        </Reveal>
        <Reveal direction="left" scaleFrom={0.98} className="order-2">
          <div className="relative h-72 overflow-hidden rounded-3xl group">
            <Image src="https://images.unsplash.com/photo-1500382017468-9049fed747ef?auto=format&fit=crop&w=1200&q=80" alt="شالیزار گیلان" fill sizes="(max-width: 1024px) 100vw, 50vw" className="object-cover transition-transform duration-700 ease-out group-hover:scale-[1.025]" />
          </div>
        </Reveal>
      </section>
    </MainLayout>
  );
}
