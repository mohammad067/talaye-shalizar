import React from "react";

export const ProductSkeleton: React.FC = () => {
  return (
    <div className="h-full overflow-hidden rounded-2xl border border-[#E5E2DA] bg-white animate-pulse" aria-hidden>
      <div className="aspect-square bg-[#EDE7DC]" />
      <div className="space-y-3 p-3">
        <div className="h-4 w-4/5 rounded-full bg-[#E5E2DA]" />
        <div className="h-3 w-full rounded-full bg-[#EEEAE3]" />
        <div className="h-5 w-2/5 rounded-full bg-[#D9D5CC]" />
      </div>
    </div>
  );
};

export const ProductGridSkeleton: React.FC = () => {
  return (
    <div className="grid grid-cols-2 lg:grid-cols-3 gap-3 md:gap-6" aria-label="در حال بارگذاری محصولات">
      {Array.from({ length: 6 }).map((_, index) => (
        <ProductSkeleton key={index} />
      ))}
    </div>
  );
};
