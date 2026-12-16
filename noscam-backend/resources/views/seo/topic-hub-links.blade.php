@if(!empty($topicHubLinks))
    <section
        data-seo-topic-hub-links="v7"
        aria-label="Chủ đề liên quan"
        style="margin:24px 0;padding:20px;border:1px solid #dbe4ef;border-radius:12px;background:#f8fafc;color:#172033"
    >
        <h2 style="font-size:20px;margin:0 0 10px;color:#172033">
            Khám phá chủ đề liên quan
        </h2>

        <p style="margin:0 0 12px;color:#475569">
            Xem thêm kiến thức, hướng dẫn và công cụ phù hợp
            với nhu cầu của bạn.
        </p>

        <ul style="margin:0;padding-left:22px">
            @foreach($topicHubLinks as $topicLink)
                <li style="margin:8px 0">
                    <a
                        href="{{ $topicLink['path'] }}"
                        style="color:#1d4ed8;font-weight:600;overflow-wrap:anywhere"
                    >{{ $topicLink['label'] }}</a>
                </li>
            @endforeach
        </ul>
    </section>
@endif
