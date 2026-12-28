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

## पैनल से वेबसाइट बदलना

- मालिक "वेबसाइट बदलें" में डॉक्टर, विभाग, फ़ोन और पता बदलते हैं। बदलाव `nch-data/hospital.sqlite` में रहते हैं (`versions` और `site_draft`), इस repo की फ़ाइलें नहीं बदलतीं।
- `.htaccess` हर पेज को `page.php` से भेजता है। बदलाव न हो, या कुछ गड़बड़ हो, तो बना-बनाया पेज जाता है। बदलाव हो तो `api/web.php` उसे `api/tpl/` के साँचे में भरता है।
- `api/tpl/` और `api/content.json` भी `build.mjs` से बनते हैं, हाथ से न बदलें। पुराने डॉक्टर या विभाग का `slug` कभी न बदलें, पैनल के बदलाव उसी से जुड़े हैं।
- पैनल में बदली हुई चीज़ पर `data.mjs` और `content.mjs` का बदलाव नहीं दिखेगा, पैनल वाला ही दिखेगा।

## स्टाफ़ पैनल (`/admin/`) और बुकिंग

- पैनल की फ़ाइलें: `admin/index.php` (लॉगिन, सेव करना, ज़्यादातर पेज), `shell.php` (मेन्यू, ऊपर की पट्टी, चार्ट), `home.php` (होम, मरीज़ का पुराना हिसाब, छापने की सूची, रिपोर्ट), `site.php` (वेबसाइट बदलना)। पैनल में inline style या script नहीं चलती (CSP)।
- OPD, योजनाएँ, फ़ोटो, पैकेज, सूचना और रिव्यू पैनल से बदलते हैं। उसके लिए build या push नहीं चाहिए।
- सारा डेटा `public_html` के बराबर वाले `nch-data` फ़ोल्डर में रहता है: `hospital.sqlite` और `photos/`। नया deploy इसे नहीं छूता। बैकअप पैनल में "वेबसाइट बदलें" के नीचे से मिलता है (उसमें पासवर्ड और key नहीं होतीं)।
- नई बुकिंग पर डॉक्टर और अस्पताल के नंबर को WhatsApp: पैनल में "WhatsApp सूचना"। नंबर, सेवा (AiSensy या Meta) और key वहीं भरते हैं, इस repo में कभी नहीं।
- पासवर्ड भूल जाएँ तो `nch-data/setup-code.txt` बनाकर उसमें कम से कम 8 अक्षर का कोड लिखें और `/admin/` खोलें।
- `api/content.json` अपने आप बनती है। `health.mjs` में बीमारियाँ, लेख और इमरजेंसी गाइड हैं।
- छापने के लिए: `print/qr-poster.pdf` और `print/emergency-guide.pdf`
- WhatsApp बॉट: `api/whatsapp.php` (Meta यहाँ मैसेज भेजता है) और `api/bot.php` (बातचीत)। पैनल में "WhatsApp बॉट" से चालू-बंद होता है। App secret इस repo में कभी नहीं। "Meta से जोड़ें" बटन messages और Subscribe webhooks दोनों चालू करता है।
