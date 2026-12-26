# Noble Care Hospital वेबसाइट

वेबसाइट के HTML पेज अपने आप बनते हैं, उन्हें हाथ से न बदलें।

- `data.mjs`: अस्पताल के तथ्य (OPD, डॉक्टर, योजनाएँ, बेड, रिव्यू)। जो `null` या खाली है वह साइट पर नहीं दिखता।
- `content.mjs`: विभाग, योजना, FAQ और ब्लॉग का लेखन, हिंदी और English
- `build.mjs`: पेज बनाने वाली स्क्रिप्ट। Node.js 18+ चाहिए, और कुछ install नहीं करना।

बदलाव के बाद: `node _build/build.mjs`, फिर commit और push।

## फ़ोटो

| फ़ोटो | फ़ाइल |
|---|---|
| पहली स्क्रीन | `images/hero.jpg` (खड़ी, 4:5, कम से कम 1000px चौड़ी) |
| डॉक्टर | `images/doctors/dr-rakesh-ola.jpg` आदि, नाम `data.mjs` के `slug` से |
| गैलरी | `images/gallery/` में रखें और `data.mjs` की `gallery` में नाम जोड़ें |

आइकन: Lucide (ISC)। फ़ॉन्ट: Mukta (SIL OFL, `fonts/OFL-LICENSE.txt`)।
