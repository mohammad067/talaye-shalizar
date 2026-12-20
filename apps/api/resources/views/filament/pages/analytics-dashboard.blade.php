<x-filament-panels::page>
    @php
        $cards = $report['cards'];
        $maxTrend = max(array_column($report['trend'], 'views') ?: [1]);
        $maxTrend = max($maxTrend, 1);
        $eventLabels = [
            'javascript_error' => 'خطای جاوااسکریپت',
            'page_not_found' => 'صفحه ۴۰۴',
            'rage_click' => 'کلیک عصبی',
            'checkout_failed' => 'خطای ثبت سفارش',
        ];
    @endphp

    <div class="analytics-dashboard space-y-6" dir="rtl">
        <section class="analytics-hero">
            <div>
                <p class="analytics-eyebrow">گزارش مدیریتی</p>
                <h2>نمای کلی عملکرد سایت</h2>
                <p>بازدید، کیفیت ترافیک، جست‌وجو، قیف خرید و نقاط اصطکاک کاربران</p>
            </div>
            <label class="analytics-filter">
                <span>بازه گزارش</span>
                <select wire:model.live="days">
                    <option value="7">۷ روز اخیر</option>
                    <option value="14">۱۴ روز اخیر</option>
                    <option value="30">۳۰ روز اخیر</option>
                </select>
            </label>
        </section>

        <section class="analytics-stat-grid">
            <article class="analytics-stat-card">
                <span>بازدید امروز</span>
                <strong>{{ number_format($cards['today_views']) }}</strong>
                <small>بازدیدکننده یکتا: {{ number_format($cards['today_unique']) }} · تغییر: {{ $cards['today_change'] }}٪</small>
            </article>
            <article class="analytics-stat-card">
                <span>بازدید انسانی {{ $report['days'] }} روز</span>
                <strong>{{ number_format($cards['period_views']) }}</strong>
                <small>کاربر یکتا: {{ number_format($cards['period_unique']) }} · تغییر: {{ $cards['period_change'] }}٪</small>
            </article>
            <article class="analytics-stat-card">
                <span>ورودی هوش مصنوعی</span>
                <strong>{{ number_format($cards['ai_sessions']) }}</strong>
                <small>{{ $cards['ai_share'] }}٪ از نشست‌های انسانی</small>
            </article>
            <article class="analytics-stat-card">
                <span>ترافیک ربات</span>
                <strong>{{ number_format($cards['bot_views']) }}</strong>
                <small>{{ $cards['bot_share'] }}٪ از کل بازدید</small>
            </article>
            <article class="analytics-stat-card analytics-stat-card--danger">
                <span>خطا و اصطکاک</span>
                <strong>{{ number_format($cards['friction']) }}</strong>
                <small>نرخ نسبت به بازدید: {{ $cards['friction_rate'] }}٪</small>
            </article>
        </section>

        <section class="analytics-grid analytics-grid--wide">
            <article class="analytics-panel analytics-panel--chart">
                <header>
                    <div><h3>روند بازدید و خطا در ۳۰ روز اخیر</h3><p>میله سبز بازدید انسانی و نشان قرمز تعداد خطاها را نمایش می‌دهد.</p></div>
                </header>
                <div class="analytics-chart" aria-label="نمودار بازدید و خطا">
                    @foreach ($report['trend'] as $point)
                        <div class="analytics-chart-column" title="{{ $point['date'] }} — {{ $point['views'] }} بازدید، {{ $point['friction'] }} خطا">
                            @if ($point['friction'] > 0)<span class="analytics-chart-error">{{ $point['friction'] }}</span>@endif
                            <span class="analytics-chart-bar" style="height: {{ max(3, round(($point['views'] / $maxTrend) * 100)) }}%"></span>
                            @if ($loop->index % 5 === 0 || $loop->last)<small>{{ $point['label'] }}</small>@endif
                        </div>
                    @endforeach
                </div>
            </article>

            <article class="analytics-panel">
                <header><div><h3>کیفیت ترافیک و دستگاه</h3><p>نشست‌های انسانی در بازه انتخاب‌شده</p></div></header>
                <div class="analytics-breakdown">
                    @forelse ($report['devices'] as $item)
                        <div><span>{{ $item['label'] }}</span><strong>{{ number_format($item['total']) }} · {{ $item['percent'] }}٪</strong></div>
                        <span class="analytics-progress"><i style="width: {{ $item['percent'] }}%"></i></span>
                    @empty
                        <p class="analytics-empty">هنوز داده‌ای ثبت نشده است.</p>
                    @endforelse
                </div>
            </article>
        </section>

        <section class="analytics-grid">
            <article class="analytics-panel">
                <header><div><h3>منبع ورود کاربران</h3><p>سهم هر کانال از نشست‌های انسانی</p></div></header>
                <div class="analytics-breakdown">
                    @forelse ($report['sources'] as $item)
                        <div><span>{{ $item['label'] }}</span><strong>{{ number_format($item['total']) }} · {{ $item['percent'] }}٪</strong></div>
                        <span class="analytics-progress"><i style="width: {{ $item['percent'] }}%"></i></span>
                    @empty
                        <p class="analytics-empty">هنوز ورودی ثبت نشده است.</p>
                    @endforelse
                </div>
                @if (count($report['ai_sources']))
                    <div class="analytics-tags">
                        @foreach ($report['ai_sources'] as $item)<span>{{ $item['label'] }}: {{ number_format($item['total']) }}</span>@endforeach
                    </div>
                @endif
            </article>

            <article class="analytics-panel">
                <header><div><h3>پربازدیدترین صفحات</h3><p>رتبه‌بندی بر اساس بازدید انسانی</p></div></header>
                <ol class="analytics-ranked-list">
                    @forelse ($report['top_pages'] as $item)
                        <li><span>{{ $loop->iteration }}</span><code dir="ltr">{{ $item['path'] }}</code><strong>{{ number_format($item['total']) }}</strong></li>
                    @empty
                        <li class="analytics-empty">هنوز صفحه‌ای بازدید نشده است.</li>
                    @endforelse
                </ol>
            </article>
        </section>

        <section class="analytics-panel">
            <header>
                <div><h3>قیف تبدیل فروشگاه</h3><p>درصد کاربران یکتایی که به هر مرحله رسیده‌اند</p></div>
            </header>
            <div class="analytics-funnel">
                @foreach ($report['funnel'] as $step)
                    <div class="analytics-funnel-step">
                        <span>{{ $step['label'] }}</span>
                        <strong>{{ number_format($step['visitors']) }}</strong>
                        <small>{{ $step['rate'] }}٪</small>
                        <i style="width: {{ max(2, $step['rate']) }}%"></i>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="analytics-panel">
            <header>
                <div><h3>جست‌وجوهای بدون نتیجه</h3><p>عبارت‌هایی که مشتری جست‌وجو کرده اما محصولی پیدا نشده است.</p></div>
                <div class="analytics-inline-stats">
                    <span>کل: <strong>{{ number_format($report['searches']['total']) }}</strong></span>
                    <span>بدون نتیجه: <strong>{{ number_format($report['searches']['zero_total']) }}</strong></span>
                    <span>نرخ: <strong>{{ $report['searches']['zero_rate'] }}٪</strong></span>
                </div>
            </header>
            <div class="overflow-x-auto">
                <table class="analytics-table">
                    <thead><tr><th>عبارت جست‌وجو</th><th>دفعات</th><th>کاربران</th><th>آخرین بار</th></tr></thead>
                    <tbody>
                        @forelse ($report['searches']['zero_terms'] as $item)
                            <tr><td>{{ $item['query'] }}</td><td>{{ number_format($item['total']) }}</td><td>{{ number_format($item['visitors']) }}</td><td dir="ltr">{{ $item['last_seen_at'] }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="analytics-empty">جست‌وجوی بدون نتیجه‌ای ثبت نشده است.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if (count($report['searches']['successful']))
                <div class="analytics-tags">
                    <strong>جست‌وجوهای موفق:</strong>
                    @foreach ($report['searches']['successful'] as $item)<span>{{ $item['query'] }} · {{ $item['total'] }} بار · {{ $item['result_count'] }} نتیجه</span>@endforeach
                </div>
            @endif
        </section>

        <section class="analytics-panel">
            <header><div><h3>خطاها و نقاط اصطکاک کاربران</h3><p>۴۰۴، خطای مرورگر، کلیک عصبی و خطای ثبت سفارش</p></div></header>
            <div class="analytics-error-stats">
                @forelse ($report['friction']['counts'] as $item)
                    <div><span>{{ $item['label'] }}</span><strong>{{ number_format($item['total']) }}</strong></div>
                @empty
                    <p class="analytics-empty">خطایی در این بازه ثبت نشده است.</p>
                @endforelse
            </div>
            <details class="analytics-details">
                <summary>آخرین رویدادهای فنی <span>{{ count($report['friction']['latest']) }} رویداد</span></summary>
                <div class="analytics-event-list">
                    @foreach ($report['friction']['latest'] as $event)
                        <article>
                            <div><strong>{{ $eventLabels[$event['type']] ?? $event['type'] }}</strong><time>{{ $event['occurred_at'] ? \Illuminate\Support\Carbon::parse($event['occurred_at'])->diffForHumans() : '' }}</time></div>
                            <code dir="ltr">{{ $event['page_path'] }}</code>
                            @if ($event['element_label'])<p>عنصر: {{ $event['element_label'] }}</p>@endif
                            @if ($event['error_message'])<p dir="ltr">{{ $event['error_message'] }}</p>@endif
                            <small>{{ match($event['device_type']) { 'mobile' => 'موبایل', 'tablet' => 'تبلت', default => 'دسکتاپ' } }}</small>
                        </article>
                    @endforeach
                </div>
            </details>
        </section>

        <p class="analytics-privacy-note">شناسه‌ها به‌صورت هش ذخیره می‌شوند؛ IP خام، ایمیل، شماره تماس و محتوای فرم‌ها در آمار ثبت نمی‌شوند.</p>
    </div>
</x-filament-panels::page>
