# Project Rules - SheetTools
- Môi trường: Windows / XAMPP (C:\xampp\htdocs\SheetTools)

## Luật tiết kiệm Token (BẮT BUỘC)
1. Chỉ đọc và sửa các file liên quan trực tiếp đến task được giao, không quét toàn bộ repo.
2. Chỉ chạy test đúng phần vừa sửa.
3. Nếu sửa lỗi quá 2 lần vẫn fail thì DỪNG LẠI và báo cáo nguyên nhân, không tự chạy vòng lặp thử tiếp.
4. Không tự ý refactor code nằm ngoài phạm vi task.

## Luật đồng bộ GitHub (BẮT BUỘC)
5. Sau khi hoàn thành task và kiểm tra không lỗi, tự động chạy `git add .`, `git commit -m "<mô tả ngắn>"` và `git push -u origin HEAD` để lưu code lên GitHub.
6. Tuyệt đối KHÔNG tự ý merge hay push thẳng vào nhánh `master`.
