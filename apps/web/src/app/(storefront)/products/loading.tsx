import { MainLayout } from "@/components/layout/MainLayout";
import { ProductGridSkeleton } from "@/features/product-catalog/components/ProductSkeleton";

export default function ProductsLoading() {
  return (
    <MainLayout>
      <div className="w-full max-w-7xl mx-auto px-4 md:px-8 py-8 md:py-16" dir="rtl">
        <div className="mb-8 space-y-3">
          <div className="h-6 w-28 rounded-full bg-[#E5E2DA] animate-pulse" />
          <div className="h-10 w-full max-w-xl rounded-full bg-[#E5E2DA] animate-pulse" />
          <div className="h-3 w-20 rounded-full bg-[#EEEAE3] animate-pulse" />
        </div>
        <div className="mb-6 h-16 rounded-2xl border border-[#E5E2DA] bg-white animate-pulse" />
        <div className="grid grid-cols-1 lg:grid-cols-4 gap-6">
          <div className="lg:col-span-3">
            <ProductGridSkeleton />
          </div>
          <div className="order-first lg:order-last h-72 rounded-2xl border border-[#E5E2DA] bg-white animate-pulse" />
        </div>
      </div>
    </MainLayout>
  );
}
