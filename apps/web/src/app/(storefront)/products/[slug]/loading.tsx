import { MainLayout } from "@/components/layout/MainLayout";

export default function ProductDetailLoading() {
  return (
    <MainLayout>
      <div className="w-full max-w-7xl mx-auto px-4 md:px-8 py-8" aria-label="در حال بارگذاری محصول">
        <div className="mb-8 h-3 w-72 max-w-full rounded-full bg-[#E5E2DA] animate-pulse" />
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-10 items-start">
          <div>
            <div className="h-[380px] md:h-[500px] rounded-3xl bg-[#EDE7DC] animate-pulse" />
            <div className="flex gap-2 mt-3">
              {Array.from({ length: 3 }).map((_, index) => (
                <div key={index} className="h-20 w-20 rounded-xl bg-[#E5E2DA] animate-pulse" />
              ))}
            </div>
          </div>
          <div className="space-y-5">
            <div className="h-3 w-32 rounded-full bg-[#EEEAE3] animate-pulse" />
            <div className="h-10 w-4/5 rounded-full bg-[#DCD8D0] animate-pulse" />
            <div className="h-4 w-full rounded-full bg-[#EEEAE3] animate-pulse" />
            <div className="h-10 w-52 rounded-full bg-[#E5E2DA] animate-pulse" />
            <div className="h-8 w-44 rounded-full bg-[#DCD8D0] animate-pulse" />
            <div className="h-14 w-full md:w-64 rounded-full bg-primary/20 animate-pulse" />
          </div>
        </div>
      </div>
    </MainLayout>
  );
}
