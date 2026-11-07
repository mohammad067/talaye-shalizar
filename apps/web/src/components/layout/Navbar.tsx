"use client";

import React, { useEffect, useState } from "react";
import { Menu } from "lucide-react";
import { Logo } from "../ui/Logo";
import { NavigationMenu } from "../ui/NavigationMenu";
import { MobileNavigation } from "../ui/MobileNavigation";
import { SearchButton } from "../ui/SearchButton";
import { CartButton } from "../ui/CartButton";
import { WishlistButton } from "../ui/WishlistButton";
import { AccountButton } from "../ui/AccountButton";
import { clsx } from "clsx";

export const Navbar: React.FC = () => {
  const [isMobileMenuOpen, setIsMobileMenuOpen] = useState(false);
  const [isScrolled, setIsScrolled] = useState(false);

  useEffect(() => {
    const updateScrolled = () => setIsScrolled(window.scrollY > 24);
    updateScrolled();
    window.addEventListener("scroll", updateScrolled, { passive: true });
    return () => window.removeEventListener("scroll", updateScrolled);
  }, []);

  return (
    <header className={clsx("sticky top-0 z-50 w-full px-2 sm:px-4 md:px-8 transition-[padding] duration-300", isScrolled ? "py-2" : "py-3 md:py-4")}>
      <nav
        className={clsx(
          "max-w-7xl mx-auto rounded-2xl md:rounded-full glass-premium px-3 sm:px-5 md:px-6 flex items-center justify-between gap-2 transition-[padding,box-shadow,border-color] duration-300",
          isScrolled ? "py-2 shadow-[0_10px_30px_rgba(30,37,34,0.10)] border-primary/15" : "py-3"
        )}
        aria-label="منوی اصلی"
      >
        <Logo />
        <NavigationMenu className="hidden lg:flex" />
        <div className="flex items-center gap-1 sm:gap-2 md:gap-3 shrink-0">
          <div className="hidden sm:block"><WishlistButton /></div>
          <CartButton />
          <AccountButton />
          <div className="hidden sm:block"><SearchButton /></div>
          <button
            type="button"
            onClick={() => setIsMobileMenuOpen(true)}
            className="lg:hidden p-2.5 rounded-full min-h-11 min-w-11"
            aria-label="باز کردن منوی اصلی"
            aria-expanded={isMobileMenuOpen}
          >
            <Menu className="w-5 h-5" />
          </button>
        </div>
      </nav>
      <MobileNavigation isOpen={isMobileMenuOpen} onClose={() => setIsMobileMenuOpen(false)} />
    </header>
  );
};

Navbar.displayName = "Navbar";
