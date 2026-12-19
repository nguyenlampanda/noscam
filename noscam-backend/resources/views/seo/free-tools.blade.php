<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | NoScam.vn</title>
    <meta name="description" content="{{ $description }}">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="NoScam.vn">
    <meta property="og:title" content="{{ $title }} | NoScam.vn">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="https://noscam.vn/brand-share-v1.jpg">
    <meta property="og:locale" content="vi_VN">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" href="/brand-logo-v1.png">
    <link rel="stylesheet" href="/free-tools-v7.css">
    <script type="application/ld+json">{!! $schemaJson !!}</script>
    <link rel="stylesheet" href="/seo-public.css?v=e50e2e70fa441828">
</head>
<body>
@include('seo.navigation')

<main class="container main tool-main">
    <nav class="tool-breadcrumb" aria-label="Đường dẫn">
        <a href="/">Trang chủ</a>
        /
        @if($tool)
            <a href="/cong-cu">Công cụ</a>
            /
            <span>{{ $tool['title'] }}</span>
        @else
            <span>Công cụ miễn phí</span>
        @endif
    </nav>

    <section class="tool-hero">
        <p class="tool-eyebrow">NOSCAM FREE TOOLS</p>
        <h1>{{ $title }}</h1>
        <p>{{ $description }}</p>
    </section>

    @if($tool)
        <section class="tool-card">
            <h2>Sử dụng công cụ</h2>
            <p>{{ $tool['intro'] }}</p>

            <form data-free-tool="{{ $tool['type'] }}" autocomplete="off">
                @if(in_array($tool['type'], ['risk', 'checklist'], true))
                    <fieldset>
                        <legend>
                            {{ $tool['type'] === 'risk'
                                ? 'Chọn các dấu hiệu bạn gặp phải'
                                : 'Đánh dấu những bước đã thực hiện' }}
                        </legend>

                        @foreach($tool['items'] as $item)
                            <label class="tool-check">
                                <input type="checkbox">
                                <span>{{ $item }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                @else
                    <label class="tool-field">
                        {{ $tool['type'] === 'engagement'
                            ? 'Tổng số lượt tương tác'
                            : 'Follower đầu kỳ' }}
                        <input data-field="first" type="number"
                               min="0" step="1"
                               inputmode="numeric" required>
                    </label>

                    @if($tool['type'] === 'engagement')
                        <label class="tool-field">
                            Phương pháp tính
                            <select data-field="method">
                                <option value="followers">Theo follower</option>
                                <option value="reach">Theo lượt tiếp cận</option>
                            </select>
                        </label>
                    @endif

                    <label class="tool-field">
                        {{ $tool['type'] === 'engagement'
                            ? 'Số follower hoặc lượt tiếp cận tương ứng'
                            : 'Follower cuối kỳ' }}
                        <input data-field="second" type="number"
                               min="{{ $tool['type'] === 'engagement' ? 1 : 0 }}"
                               step="1" inputmode="numeric" required>
                    </label>
                @endif

                <div class="tool-actions">
                    <button type="button" data-calculate>Xem kết quả</button>
                    <button type="reset" class="tool-secondary">Đặt lại</button>
                </div>

                <output data-result class="tool-result" aria-live="polite">
                    Kết quả sẽ hiển thị tại đây.
                </output>
            </form>

            <noscript>
                <p>Vui lòng bật JavaScript để sử dụng chức năng tính toán.</p>
            </noscript>

            <p class="tool-note">
                Công cụ xử lý dữ liệu ngay trên trình duyệt.
                Không yêu cầu mật khẩu, OTP hoặc thông tin đăng nhập.
            </p>
        </section>

        <section class="tool-card">
            <h2>Cách hiểu kết quả</h2>

            @if($tool['type'] === 'engagement')
                <p>Tỷ lệ tương tác = Tổng lượt tương tác / Mẫu số × 100%.</p>
                <p>Ví dụ: 250 lượt tương tác trên 5.000 follower tương ứng 5%.</p>
                <p>Chỉ so sánh các kết quả sử dụng cùng phương pháp và khoảng thời gian. Tỷ lệ có thể vượt 100% khi một người thực hiện nhiều tương tác.</p>
            @elseif($tool['type'] === 'growth')
                <p>Tăng trưởng = (Follower cuối kỳ − Follower đầu kỳ) / Follower đầu kỳ × 100%.</p>
                <p>Ví dụ: tăng từ 1.000 lên 1.200 follower tương ứng tăng 20%.</p>
                <p>Nếu đầu kỳ bằng 0, công cụ chỉ tính số lượng thay đổi. Tỷ lệ phần trăm không xác định.</p>
            @elseif($tool['type'] === 'risk')
                <p>Kết quả chỉ phản ánh số dấu hiệu bạn đã chọn, không phải xác suất lừa đảo.</p>
                <p>Không có dấu hiệu được chọn không đồng nghĩa với giao dịch an toàn.</p>
                <p>Không sử dụng kết quả để kết luận hoặc công khai cáo buộc người khác.</p>
            @else
                <p>Tỷ lệ hoàn thành phản ánh số bước đã đánh dấu trên tổng số bước.</p>
                <p>Hoàn thành toàn bộ checklist không bảo đảm an toàn tuyệt đối hoặc khả năng thu hồi tiền.</p>
            @endif
        </section>

        <section class="tool-card">
            <h2>Tài nguyên liên quan</h2>
            <ul>
                @foreach($tool['links'] as $link)
                    <li><a href="{{ $link[0] }}">{{ $link[1] }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    <section>
        <h2>{{ $tool ? 'Công cụ miễn phí khác' : 'Danh sách công cụ miễn phí' }}</h2>
        <div class="tool-grid">
            @foreach($tools as $entry)
                @continue($tool && $tool['slug'] === $entry['slug'])

                <article class="tool-card tool-directory-card"
                         data-tool-slug="{{ $entry['slug'] }}">
                    <div class="tool-card-icon" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24"
                             fill="none" stroke="currentColor"
                             stroke-width="1.8" stroke-linecap="round"
                             stroke-linejoin="round">
                            @switch($entry['slug'])
                                @case('kiem-tra-rui-ro-giao-dich')
                                    <path d="M12 3 3 7v5c0 5 4 8 9 10 5-2 9-5 9-10V7Z"/>
                                    <path d="M12 8v5m0 3h.01"/>
                                    @break
                                @case('checklist-mua-hang-online')
                                    <rect x="5" y="6" width="14" height="15" rx="2"/>
                                    <path d="M9 6V5a3 3 0 0 1 6 0v1M9 13l2 2 4-4"/>
                                    @break
                                @case('kiem-tra-bao-mat-tai-khoan')
                                    <rect x="4" y="10" width="16" height="11" rx="3"/>
                                    <path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>
                                    @break
                                @case('tinh-ty-le-tuong-tac')
                                    <path d="M4 20V12m5 8V8m6 12V4m5 16V10"/>
                                    @break
                                @case('tinh-tang-truong-follower')
                                    <path d="m3 18 6-6 4 4 8-10m-6 0h6v6"/>
                                    @break
                                @default
                                    <rect x="5" y="3" width="14" height="18" rx="2"/>
                                    <path d="m8 10 2 2 5-5m-7 9h8"/>
                            @endswitch
                        </svg>
                    </div>
                    <h3>
                        <a href="/{{ $entry['slug'] }}">{{ $entry['title'] }}</a>
                    </h3>
                    <p>{{ $entry['description'] }}</p>
                    <a class="tool-link" href="/{{ $entry['slug'] }}">Sử dụng miễn phí</a>
                </article>
            @endforeach
        </div>
    </section>

    {{-- NOSCAM_TOPIC_HUB_REVERSE_V7 --}}
    @php
        $topicHubCatalog = json_decode(
            file_get_contents(
                resource_path('seo/topic-hub-links-v7.json')
            ),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $topicHubDefinitions = json_decode(
            file_get_contents(
                resource_path('seo/topic-hubs-v7.json')
            ),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $topicHubSelected = $tool
            ? ($topicHubCatalog['tools'][$tool['slug']] ?? [])
            : array_column($topicHubDefinitions, 'slug');

        $topicHubLinks = [];

        foreach ($topicHubDefinitions as $topicHubDefinition) {
            if (
                in_array(
                    $topicHubDefinition['slug'],
                    $topicHubSelected,
                    true
                )
            ) {
                $topicHubLinks[] = [
                    'path' => '/' . $topicHubDefinition['slug'],
                    'label' => $topicHubDefinition['heading'],
                ];
            }
        }
    @endphp

    @include('seo.topic-hub-links', [
        'topicHubLinks' => $topicHubLinks
    ])

</main>

@include('seo.footer')

@if($tool)
<script type="module" src="/free-tools-ui-v7.js"></script>
@endif
<script src="/seo-analytics.js" defer></script>
<script src="/seo-live-presence.js?v=3" defer></script>
<details style="max-width:960px;margin:16px auto;padding:12px">
        <summary>Quyền riêng tư và thống kê truy cập</summary>
        <p>NoScam sử dụng mã phiên, nhóm trang, nguồn truy cập
        và thời gian hoạt động để cải thiện website.
        Trên các bài viết, hệ thống còn thống kê lượt bấm
        nút dịch vụ, Zalo và gọi điện, không ghi nội dung liên hệ.</p>
        <p>Dữ liệu phiên được lưu khoảng 30 ngày kể từ lần hoạt động cuối;
        dữ liệu lượt bấm được lưu khoảng 30 ngày kể từ thời điểm
        ghi nhận. Bạn có thể tắt cả hai loại thống kê trên
        trình duyệt này.</p>
        <p>Lựa chọn này không tắt nhật ký bảo mật,
        giao dịch hoặc thống kê mạng Cloudflare.</p>
        <p>Khi bật thống kê, NoScam ghi nhận trạng thái hoạt động gần đây, nhóm trang và thông tin thiết bị (hãng, model nếu có, hệ điều hành, trình duyệt và chế độ PWA). Nếu đã đăng nhập, trạng thái được liên kết với tài khoản để quản trị viên hỗ trợ vận hành. Dữ liệu được dọn định kỳ, thông thường trong 10–15 phút sau lần hoạt động cuối. Bạn có thể tắt tính năng này cùng thống kê truy cập.</p>
        <button type="button" id="seo-analytics-toggle">
            Tùy chọn thống kê truy cập
        </button>
        <p id="seo-analytics-status" aria-live="polite"></p>
    </details>
</body>
</html>
