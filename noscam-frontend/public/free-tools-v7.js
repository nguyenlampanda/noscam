export function validCount(value) {
    const raw = String(value).trim();

    if (!/^\d+$/.test(raw)) {
        throw new Error('Vui lòng nhập số nguyên không âm.');
    }

    const number = Number(raw);

    if (!Number.isSafeInteger(number)) {
        throw new Error('Giá trị vượt quá giới hạn hỗ trợ.');
    }

    return number;
}

export function engagement(interactions, audience) {
    const total = validCount(interactions);
    const base = validCount(audience);

    if (base === 0) {
        throw new Error('Mẫu số phải lớn hơn 0.');
    }

    return total / base * 100;
}

export function followerGrowth(start, end) {
    const first = validCount(start);
    const last = validCount(end);

    return {
        difference: last - first,
        percent: first === 0
            ? null
            : (last - first) / first * 100
    };
}

export function checklistProgress(checked, total) {
    const count = validCount(checked);
    const size = validCount(total);

    if (!size || count > size) {
        throw new Error('Số mục không hợp lệ.');
    }

    return count / size * 100;
}

export function riskSummary(checked, total) {
    checklistProgress(checked, total);

    return {
        count: Number(checked),
        message: Number(checked) > 0
            ? 'Có dấu hiệu cần xác minh thêm. Hãy tạm dừng giao dịch nếu chưa kiểm tra được.'
            : 'Chưa chọn dấu hiệu nào. Điều này không chứng minh giao dịch an toàn.'
    };
}
