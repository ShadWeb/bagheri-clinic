# Image sources

All images were embedded as base64 data URIs in the owner-supplied reference file
`bagheri-clinic.html`. They were extracted by `tools/extract.py`, resized to max 1400 px
wide and converted to WebP (quality 80). No external image is hotlinked.

| File | Original | Use on site | Notes |
|---|---|---|---|
| `img-01.webp` | reference data URI | not used | 71×71 avatar (testimonials removed) |
| `img-02.webp` | reference data URI | not used | 72×71 avatar |
| `img-03.webp` | reference data URI | not used | 71×71 avatar |
| `img-04.webp` | reference data URI | not used | Generic stock doctor with stethoscope; **not** the real doctor, so replaced by `hero-tooth.svg` |
| `img-05.webp` | reference data URI | About section | Stock-like dental treatment photo; presented as clinic environment, not as the doctor |
| `img-06.webp` | reference data URI | Service card — implant | Owner-provided reference asset |
| `img-07.webp` | reference data URI | Service card — wisdom tooth | Owner-provided reference asset |
| `img-08.webp` | reference data URI | Service card — orthodontics | Owner-provided reference asset |
| `img-09.webp` | reference data URI | Service card — prosthetics | Owner-provided reference asset |
| `img-10.webp` | reference data URI | Service card — bone graft | Owner-provided reference asset |
| `img-11.webp` | reference data URI | Service card — smile design | Owner-provided reference asset |
| `img-12.webp` … `img-17.webp` | reference data URI | Gallery | Owner-provided reference assets; real-patient consent to be confirmed |
| `img-18.webp` … `img-20.webp` | reference data URI | not used | Avatars (testimonials removed) |
| `img-21.webp` | reference data URI | not used | Insurance/bank logos; partnership unverified |
| `hero-tooth.svg` | original, created for this project | Hero | Brand-colour tooth illustration; replaces the stock doctor photo |

Fonts: **Vazirmatn v33.003** (SIL Open Font License) by Saber Rastikerdar,
downloaded at build time from the official jsDelivr mirror and self-hosted in
`public_html/assets/fonts/`. No runtime CDN.
