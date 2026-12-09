# Third-party notices

The local QR-code encoder in `assets/js/qr.js` is derived from the `vendor/QRCode` implementation distributed with the `qrcode-terminal` npm package. The source package is distributed under the Apache License 2.0. The QR implementation originates from the widely used QRCode implementation by Kazuhiko Arase. It is bundled locally so room invite QR codes do not send URLs or user data to a third-party QR service.

No external QR service is contacted by the application.

## Vazirmatn

The interface bundles local Arabic and Latin subsets of Vazirmatn in weights 400, 500 and 700. Vazirmatn is distributed under the SIL Open Font License 1.1. The complete license text is included at `assets/fonts/LICENSE-Vazirmatn.txt`. No external font service is contacted.

## Historical avatar migration
نسخه ۳.۱ هیچ آواتار انتخابی را از سرویس خارجی بارگذاری نمی‌کند. مسیرهای قدیمی Koboyo فقط برای نگاشت مهاجرتی به آواتارهای Self-hosted جدید شناسایی می‌شوند و درخواست شبکه‌ای به Koboyo انجام نمی‌شود.

## Original additions in 3.3.0-rc2

The 20 vector pictograms, 20 film clue descriptions and 12 synthesized melodies added for this release were authored for this project. No film frames, commercial song recordings or copied dialogue were added. Film titles identify the subjects of original factual clues. The melodies are project-original demo clues, not recordings of famous songs. Existing asset/license notices above remain applicable.

The Apache 2.0 license text for the bundled QR encoder is in
`assets/js/LICENSE-qrcode-terminal.txt`.
