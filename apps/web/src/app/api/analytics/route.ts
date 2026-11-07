import { NextResponse } from "next/server";

const MAX_BODY_BYTES = 64 * 1024;

export async function POST(request: Request) {
  const body = await request.text();

  if (new TextEncoder().encode(body).byteLength > MAX_BODY_BYTES) {
    return NextResponse.json({ message: "بسته آمار بیش از حد بزرگ است." }, { status: 413 });
  }

  try {
    JSON.parse(body);
  } catch {
    return NextResponse.json({ message: "ساختار آمار معتبر نیست." }, { status: 422 });
  }

  const apiBase = (process.env.LARAVEL_API_URL ?? "http://127.0.0.1:8000/api/v1").replace(/\/$/, "");

  try {
    const response = await fetch(`${apiBase}/analytics/events`, {
      method: "POST",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        "User-Agent": request.headers.get("user-agent") ?? "Talaye-Shalizar-Storefront",
      },
      body,
      cache: "no-store",
    });

    return new NextResponse(null, { status: response.status });
  } catch {
    return NextResponse.json({ message: "سرویس آمار در دسترس نیست." }, { status: 502 });
  }
}
