<?php

namespace App\Services\Seo;

use App\Models\SeoArticle;

final class SeoAuthority
{
    public function describe(SeoArticle $article): array
    {
        $slug = $article->slug;

        $summary = trim((string) $article->description);

        $notice = match (true) {
            str_starts_with($slug, 'tang-') =>
                'Tương tác trả phí hoặc tương tác không tự nhiên có thể '
                .'vi phạm chính sách của nền tảng. Tương tác có thể bị '
                .'loại bỏ và tài khoản có thể bị hạn chế. Không có bảo '
                .'đảm về lượt tiếp cận tự nhiên, doanh thu, thứ hạng '
                .'tìm kiếm hoặc khả năng duy trì tương tác.',

            str_starts_with($slug, 'report-') =>
                'Chỉ sử dụng quy trình báo cáo đối với nội dung có căn '
                .'cứ vi phạm thực tế. Không báo cáo sai sự thật, quấy '
                .'rối hoặc sử dụng báo cáo để gây bất lợi cho đối thủ. '
                .'Quyết định xử lý thuộc về nền tảng.',

            $slug === 'dich-vu-sms' =>
                'Chỉ gửi tin nhắn khi có căn cứ và sự đồng ý phù hợp '
                .'của người nhận. Không sử dụng dịch vụ để phát tán '
                .'tin nhắn rác, giả mạo hoặc thu thập trái phép '
                .'thông tin cá nhân.',

            $slug === 'dich-vu-dang-bao' =>
                'Cần phân biệt nội dung quảng cáo với nội dung biên '
                .'tập độc lập. Liên kết trả phí cần được khai báo '
                .'phù hợp. Việc đăng bài không bảo đảm thứ hạng '
                .'tìm kiếm hoặc được hệ thống AI trích dẫn.',

            default =>
                'Chỉ yêu cầu hỗ trợ đối với tài khoản hoặc tài sản '
                .'số thuộc quyền quản lý hợp pháp. Không cung cấp '
                .'mật khẩu, mã OTP hoặc mã dự phòng qua tin nhắn. '
                .'Kết quả xử lý phụ thuộc tình trạng thực tế và '
                .'quyết định của nền tảng.',
        };

        return [
            'summary' => $summary,
            'publisher' => 'NoScam.vn',
            'notice' => $notice,
            'about_url' => '/about',
            'guide_url' => '/guide',
        ];
    }
}
