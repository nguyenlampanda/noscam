import { DIGITAL_REPORT_CONTENT } from './digitalReportContent.mjs'
import { ACCOUNT_SUPPORT_CONTENT } from './accountSupportContent.mjs'
import { OTHER_SOCIAL_CONTENT } from './otherSocialContent.mjs'
import { TIKTOK_INSTAGRAM_CONTENT } from './tiktokInstagramContent.mjs'
import { FACEBOOK_CONTENT } from './facebookContent.mjs'

export const SEO_CONTENT = {
  'tang-follow': {
    sections: [
      ['Tăng follow mạng xã hội là gì?',
       'Follow là chỉ số người theo dõi tài khoản, trang cá nhân hoặc kênh nội dung. Mỗi nền tảng có cách tính và quản lý người theo dõi khác nhau.'],
      ['Phát triển tài khoản lâu dài',
       'Xây dựng lịch đăng bài, xác định nhóm khách hàng mục tiêu và theo dõi chất lượng tương tác. Không nên chỉ đánh giá hiệu quả dựa trên số lượng follow.'],
    ],
    faq: [
      ['Nhiều follow có đồng nghĩa với nhiều khách hàng không?',
       'Không. Hiệu quả kinh doanh còn phụ thuộc vào nội dung, sản phẩm và mức độ phù hợp của người theo dõi.'],
    ],
  },

  'tang-follow-facebook': {
    sections: [
      ['Phát triển trang cá nhân và Fanpage Facebook',
       'Trang cá nhân và Fanpage có mục đích sử dụng khác nhau. Fanpage phù hợp với doanh nghiệp, cửa hàng, thương hiệu và nhà sáng tạo nội dung.'],
      ['Xây dựng cộng đồng người theo dõi',
       'Nên hoàn thiện thông tin trang, đăng nội dung hữu ích, phản hồi bình luận và sử dụng các công cụ quảng bá chính thức của Facebook.'],
    ],
    faq: [
      ['Follow và lượt thích Fanpage có giống nhau không?',
       'Không hoàn toàn. Người theo dõi và người thích trang là những chỉ số khác nhau.'],
    ],
  },

  'tang-follow-tiktok': {
    sections: [
      ['Phát triển kênh TikTok',
       'Kênh TikTok cần chủ đề rõ ràng, nội dung nhất quán và video phù hợp với nhóm người xem mục tiêu.'],
      ['Những chỉ số cần theo dõi',
       'Ngoài số người theo dõi, hãy quan tâm đến thời gian xem, tỷ lệ xem hết video và lượt tương tác tự nhiên.'],
    ],
    faq: [
      ['Nhiều follow có bảo đảm video lên xu hướng không?',
       'Không. Việc phân phối video phụ thuộc vào nhiều yếu tố và hệ thống đề xuất của TikTok.'],
    ],
  },

  'tang-follow-instagram': {
    sections: [
      ['Phát triển tài khoản Instagram',
       'Instagram phù hợp với nội dung hình ảnh, video ngắn, thương hiệu cá nhân và giới thiệu sản phẩm.'],
      ['Tối ưu hồ sơ Instagram',
       'Sử dụng ảnh đại diện rõ ràng, phần giới thiệu phù hợp, nội dung nhất quán và Reels có giá trị đối với người xem.'],
    ],
    faq: [
      ['Followers có phản ánh doanh thu không?',
       'Không trực tiếp. Cần theo dõi thêm lượt tiếp cận, tin nhắn và tỷ lệ chuyển đổi.'],
    ],
  },

  'tang-like-facebook': {
    sections: [
      ['Lượt thích và cảm xúc Facebook',
       'Like và reaction thể hiện phản hồi của người dùng đối với bài viết, hình ảnh hoặc video.'],
      ['Cải thiện tương tác bài viết',
       'Nên sử dụng nội dung phù hợp với cộng đồng, hình ảnh rõ ràng và câu hỏi khuyến khích thảo luận tự nhiên.'],
    ],
    faq: [
      ['Nhiều lượt thích có bảo đảm tiếp cận cao không?',
       'Không. Lượt tiếp cận phụ thuộc vào nhiều yếu tố ngoài số lượt thích.'],
    ],
  },

  'tang-like-tiktok': {
    sections: [
      ['Lượt tim trên TikTok',
       'Lượt tim thể hiện phản hồi đối với video nhưng không phải chỉ số duy nhất để đánh giá chất lượng nội dung.'],
      ['Cải thiện chất lượng video',
       'Tập trung vào phần mở đầu, hình ảnh, âm thanh và thông tin hữu ích cho người xem.'],
    ],
    faq: [
      ['Lượt tim có bảo đảm video viral không?',
       'Không có phương pháp nào bảo đảm video sẽ viral.'],
    ],
  },

  'tang-like-instagram': {
    sections: [
      ['Lượt thích bài viết Instagram',
       'Lượt thích là một trong các chỉ số tương tác của ảnh, video và Reels.'],
      ['Đánh giá hiệu quả nội dung',
       'Nên kết hợp lượt thích với lượt lưu, chia sẻ, bình luận và lượt tiếp cận.'],
    ],
    faq: [
      ['Có nên chỉ theo dõi lượt like không?',
       'Không. Cần xem xét nhiều chỉ số để đánh giá hiệu quả thực tế.'],
    ],
  },

  'tang-view-facebook': {
    sections: [
      ['Lượt xem video Facebook',
       'Lượt xem giúp đánh giá khả năng tiếp cận nội dung video và Reels.'],
      ['Tối ưu nội dung video',
       'Nên cải thiện chất lượng hình ảnh, phụ đề, thời lượng và khả năng giữ chân người xem.'],
    ],
    faq: [
      ['Lượt xem có đồng nghĩa với số người xem riêng biệt không?',
       'Không nhất thiết. Cách tính phụ thuộc vào định nghĩa chỉ số của nền tảng.'],
    ],
  },

  'tang-view-tiktok': {
    sections: [
      ['Lượt xem video TikTok',
       'View là chỉ số cần được xem cùng thời gian xem và mức độ tương tác của khán giả.'],
      ['Cải thiện khả năng giữ chân người xem',
       'Video nên có nội dung rõ ràng, mở đầu thu hút và truyền tải đúng thông tin đã giới thiệu.'],
    ],
    faq: [
      ['Có thể bảo đảm video lên xu hướng không?',
       'Không. Hệ thống đề xuất của TikTok không bảo đảm kết quả cho từng video.'],
    ],
  },

  'tang-view-instagram': {
    sections: [
      ['Lượt xem Instagram Reels',
       'Reels là định dạng video giúp nhà sáng tạo và doanh nghiệp tiếp cận khán giả.'],
      ['Đánh giá hiệu quả Reels',
       'Theo dõi thời gian xem, lượt chia sẻ, lượt lưu và phản hồi của người xem.'],
    ],
    faq: [
      ['View và reach có giống nhau không?',
       'Không. Lượt xem và số tài khoản tiếp cận là các chỉ số khác nhau.'],
    ],
  },

  'tang-sub-youtube': {
    sections: [
      ['Người đăng ký kênh YouTube',
       'Subscriber là người đăng ký theo dõi nội dung của kênh YouTube.'],
      ['Phát triển kênh bền vững',
       'Xây dựng chủ đề nhất quán, tiêu đề chính xác, hình thu nhỏ phù hợp và nội dung có giá trị.'],
    ],
    faq: [
      ['Nhiều sub có bảo đảm bật kiếm tiền không?',
       'Không. YouTube còn có các điều kiện và quy định xét duyệt riêng, bao gồm chính sách về tương tác không hợp lệ.'],
    ],
  },

  'tang-follow-threads': {
    sections: [
      ['Xây dựng cộng đồng Threads',
       'Threads phù hợp với nội dung thảo luận, chia sẻ quan điểm và kết nối cộng đồng.'],
      ['Phát triển nội dung',
       'Tham gia thảo luận phù hợp, đăng nội dung có giá trị và duy trì tương tác tự nhiên.'],
    ],
    faq: [
      ['Threads và Instagram có giống nhau không?',
       'Hai nền tảng có liên hệ với nhau nhưng có đặc điểm nội dung và tương tác khác nhau.'],
    ],
  },

  'tang-follow-twitter': {
    sections: [
      ['Phát triển tài khoản X và Twitter',
       'X, trước đây là Twitter, là nền tảng chia sẻ thông tin và thảo luận trực tuyến.'],
      ['Xây dựng thương hiệu trên X',
       'Hoàn thiện hồ sơ, chia sẻ thông tin chính xác và tham gia các cuộc thảo luận liên quan đến lĩnh vực hoạt động.'],
    ],
    faq: [
      ['Twitter và X có phải cùng nền tảng không?',
       'Có. X là tên thương hiệu được sử dụng sau Twitter.'],
    ],
  },

  'mo-khoa-facebook': {
    sections: [
      ['Facebook bị khóa hoặc vô hiệu hóa',
       'Tài khoản có thể bị hạn chế do vấn đề bảo mật, hoạt động bất thường hoặc vi phạm chính sách.'],
      ['Khôi phục tài khoản chính chủ',
       'Kiểm tra thông báo đăng nhập, sử dụng quy trình xác minh hoặc kháng nghị chính thức của Facebook. Không cung cấp mật khẩu và mã OTP cho người lạ.'],
    ],
    faq: [
      ['Có bảo đảm mở khóa Facebook thành công không?',
       'Không. Quyết định khôi phục thuộc về Facebook và phụ thuộc vào từng trường hợp.'],
    ],
  },

  'mo-khoa-tiktok': {
    sections: [
      ['TikTok bị khóa tài khoản',
       'Kiểm tra thông báo của TikTok để xác định lý do tài khoản bị hạn chế.'],
      ['Gửi kháng nghị hợp lệ',
       'Sử dụng chức năng kháng nghị trong ứng dụng hoặc trung tâm hỗ trợ chính thức. Cung cấp thông tin chính xác về tài khoản thuộc quyền sở hữu.'],
    ],
    faq: [
      ['Có thể bảo đảm mở khóa TikTok không?',
       'Không. Kết quả phụ thuộc vào quá trình xét duyệt của TikTok.'],
    ],
  },

  'mo-khoa-instagram': {
    sections: [
      ['Instagram bị khóa hoặc mất quyền truy cập',
       'Người dùng nên kiểm tra email bảo mật và thông báo đăng nhập để xác định tình trạng tài khoản.'],
      ['Khôi phục quyền truy cập Instagram',
       'Sử dụng chức năng đặt lại mật khẩu, xác minh danh tính hoặc kháng nghị chính thức của Instagram.'],
    ],
    faq: [
      ['Có nên cung cấp mã xác thực cho người hỗ trợ không?',
       'Không. Mã xác thực và mã khôi phục cần được giữ bí mật.'],
    ],
  },

  'lay-lai-facebook-bi-hack': {
    sections: [
      ['Dấu hiệu Facebook bị chiếm quyền',
       'Mật khẩu bị thay đổi, xuất hiện thiết bị lạ hoặc thông tin liên hệ bị sửa là những dấu hiệu cần kiểm tra.'],
      ['Bảo vệ và khôi phục tài khoản',
       'Sử dụng facebook.com/hacked, bảo mật email liên kết, kiểm tra thiết bị đăng nhập và bật xác thực hai yếu tố sau khi lấy lại quyền truy cập.'],
    ],
    faq: [
      ['Có nên gửi mật khẩu hoặc OTP cho người khác không?',
       'Không. Chỉ nhập thông tin xác thực trên giao diện chính thức của Facebook.'],
    ],
  },

  'khoi-phuc-tai-khoan': {
    sections: [
      ['Khôi phục tài khoản mạng xã hội',
       'Việc khôi phục cần được thực hiện bởi chủ tài khoản hoặc người được ủy quyền hợp lệ.'],
      ['Chuẩn bị thông tin xác minh',
       'Kiểm tra email, số điện thoại liên kết, thiết bị từng đăng nhập và thông báo bảo mật của nền tảng.'],
    ],
    faq: [
      ['Mọi tài khoản đều có thể khôi phục không?',
       'Không. Khả năng khôi phục phụ thuộc vào quyền sở hữu và quy định của nền tảng.'],
    ],
  },

  'bao-mat-tai-khoan': {
    sections: [
      ['Bảo vệ tài khoản mạng xã hội',
       'Sử dụng mật khẩu riêng biệt, xác thực hai yếu tố và kiểm tra các phiên đăng nhập định kỳ.'],
      ['Phòng tránh lừa đảo',
       'Không truy cập đường dẫn đăng nhập đáng ngờ, không chia sẻ OTP và kiểm tra nguồn gốc các yêu cầu xác minh tài khoản.'],
    ],
    faq: [
      ['Có nên dùng chung mật khẩu cho nhiều tài khoản không?',
       'Không. Mỗi tài khoản nên có mật khẩu riêng.'],
    ],
  },

  'report-facebook': {
    sections: [
      ['Báo cáo nội dung vi phạm Facebook',
       'Người dùng có thể báo cáo tài khoản giả mạo, hành vi lừa đảo hoặc nội dung thực sự vi phạm chính sách.'],
      ['Gửi báo cáo chính xác',
       'Sử dụng chức năng báo cáo chính thức, chọn đúng lý do và lưu giữ bằng chứng hợp lệ. Không gửi báo cáo sai sự thật.'],
    ],
    faq: [
      ['Report có bảo đảm tài khoản bị xóa không?',
       'Không. Facebook quyết định biện pháp xử lý sau khi xem xét báo cáo.'],
    ],
  },

  'report-tiktok': {
    sections: [
      ['Báo cáo vi phạm trên TikTok',
       'Sử dụng chức năng báo cáo đối với nội dung hoặc tài khoản có dấu hiệu vi phạm thực tế.'],
      ['Chuẩn bị bằng chứng',
       'Lưu thông tin liên quan và mô tả trung thực hành vi vi phạm khi gửi báo cáo.'],
    ],
    faq: [
      ['Có thể báo cáo tài khoản chỉ vì không thích họ không?',
       'Không nên. Báo cáo cần dựa trên hành vi vi phạm thực tế.'],
    ],
  },

  'report-instagram': {
    sections: [
      ['Báo cáo tài khoản Instagram giả mạo',
       'Instagram cung cấp cơ chế báo cáo tài khoản giả mạo, lừa đảo và nội dung vi phạm.'],
      ['Bảo vệ danh tính và thương hiệu',
       'Sử dụng quy trình báo cáo chính thức và cung cấp bằng chứng quyền sở hữu khi được yêu cầu.'],
    ],
    faq: [
      ['Report Instagram có bảo đảm xóa tài khoản không?',
       'Không. Quyết định xử lý thuộc về Instagram.'],
    ],
  },

  'dich-vu-dang-bao': {
    sections: [
      ['Truyền thông báo chí và PR thương hiệu',
       'Nội dung báo chí có thể giúp doanh nghiệp giới thiệu sản phẩm, hoạt động và thông tin thương hiệu.'],
      ['Chuẩn bị nội dung đăng báo',
       'Thông tin cần chính xác, có nguồn gốc rõ ràng và tuân thủ quy định của đơn vị xuất bản.'],
    ],
    faq: [
      ['Đăng báo có bảo đảm lên top Google không?',
       'Không. Thứ hạng tìm kiếm phụ thuộc vào nhiều yếu tố.'],
    ],
  },

  'dich-vu-sms': {
    sections: [
      ['SMS trong hoạt động doanh nghiệp',
       'SMS có thể được sử dụng để gửi thông báo, chăm sóc khách hàng và truyền tải thông tin phù hợp.'],
      ['Sử dụng SMS đúng quy định',
       'Cần bảo vệ dữ liệu cá nhân, tôn trọng sự đồng ý của người nhận và tuân thủ quy định chống tin nhắn rác.'],
    ],
    faq: [
      ['Xem chi phí dịch vụ SMS ở đâu?',
       'Thông tin giá và điều kiện sử dụng được hiển thị tại danh mục dịch vụ đang hoạt động.'],
    ],
  },
  ...FACEBOOK_CONTENT,
  ...TIKTOK_INSTAGRAM_CONTENT,
  ...OTHER_SOCIAL_CONTENT,
  ...ACCOUNT_SUPPORT_CONTENT,
  ...DIGITAL_REPORT_CONTENT,
}

export function getSeoContent(page) {
  return SEO_CONTENT[page.slug] || null
}
