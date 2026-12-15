import {
    engagement,
    followerGrowth,
    checklistProgress,
    riskSummary
} from './free-tools-v7.mjs';

const format = new Intl.NumberFormat('vi-VN', {
    maximumFractionDigits: 2
});

for (const form of document.querySelectorAll('[data-free-tool]')) {
    const output = form.querySelector('[data-result]');
    const type = form.dataset.freeTool;

    function calculate() {
        try {
            const data = {
                get(name) {
                    return form.querySelector(
                        `[data-field="${name}"]`
                    )?.value ?? '';
                }
            };

            if (type === 'engagement') {
                const result = engagement(
                    data.get('first') ?? '',
                    data.get('second') ?? ''
                );

                output.textContent =
                    `Tỷ lệ tương tác theo ${
                        data.get('method') === 'reach'
                            ? 'lượt tiếp cận'
                            : 'follower'
                    }: ${format.format(result)}%`;
            } else if (type === 'growth') {
                const result = followerGrowth(
                    data.get('first') ?? '',
                    data.get('second') ?? ''
                );

                const percent = result.percent === null
                    ? 'Không xác định vì đầu kỳ bằng 0.'
                    : `${format.format(result.percent)}%`;

                output.textContent =
                    `Thay đổi: ${format.format(result.difference)} follower. Tỷ lệ: ${percent}`;
            } else {
                const boxes = [
                    ...form.querySelectorAll('input[type="checkbox"]')
                ];

                const count = boxes.filter(box => box.checked).length;

                if (type === 'risk') {
                    const result = riskSummary(count, boxes.length);

                    output.textContent =
                        `${count}/${boxes.length} dấu hiệu đã chọn. ${result.message}`;
                } else {
                    const progress = checklistProgress(count, boxes.length);

                    output.textContent =
                        `Đã hoàn thành ${count}/${boxes.length} bước (${format.format(progress)}%).`;
                }
            }
        } catch (error) {
            output.textContent = error.message;
        }
    }

    form.querySelector('[data-calculate]')
        ?.addEventListener('click', calculate);

    form.addEventListener('submit', event => {
        event.preventDefault();
        calculate();
    });

    form.addEventListener('change', () => {
        if (type === 'risk' || type === 'checklist') {
            calculate();
        }
    });

    form.addEventListener('reset', () => {
        queueMicrotask(() => {
            output.textContent = 'Đã đặt lại công cụ.';
        });
    });
}
