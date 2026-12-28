// ============================================================================
// अस्पताल की असली जानकारी सिर्फ़ इसी फ़ाइल में बदलें, फिर: node _build/build.mjs
//
// null = जानकारी अभी नहीं मिली। null वाली कोई चीज़ वेबसाइट पर नहीं दिखती,
// या उसकी जगह "फ़ोन पर पूछें" दिखता है। अंदाज़े से कुछ न भरें।
// दो भाषाओं वाली चीज़ें: ['हिंदी', 'English']
// ============================================================================

export const hospital = {
  name: 'Noble Care Hospital',
  site: 'https://noblecarehospital.com',
  phone: '01572-271272',
  phoneLink: 'tel:+911572271272',
  whatsapp: '94625 38430',
  whatsappNumber: '919462538430',
  email: 'noblesikar@gmail.com',
  place: ['बस डिपो तिराहा', 'Bus Depot Tiraha'], // नीचे के दोनों पतों में भी यही लिखें
  address: ['बस डिपो तिराहा, सीकर, राजस्थान', 'Bus Depot Tiraha, Sikar, Rajasthan'],
  mapQuery: 'Noble Care Hospital, Bus Depot Tiraha, Sikar, Rajasthan',

  opd: null,           // जैसे ['सोमवार से शनिवार, सुबह 9 से शाम 6', 'Mon to Sat, 9 am to 6 pm']
  // OPD के मरीज़ों के लिए फ़ार्मेसी का समय। इमरजेंसी के मरीज़ों के लिए वह 24×7 खुली है।
  pharmacyOpd: ['सुबह 9 से शाम 7 बजे तक', '9 am to 7 pm'],
  established: null,   // जैसे 2010
  beds: null,          // जैसे 50
  surgeries: null,     // जैसे '5,000+'
  googleRating: null,  // जैसे 4.6
  googleReviews: null, // जैसे 320
  googleUrl: 'https://www.google.com/search?q=Noble+Care+Hospital+Sikar+reviews',
};

// जो योजना अभी मान्य है, सिर्फ़ उसका कोड यहाँ जोड़ें। उसका कार्ड और पेज अपने आप बन जाएगा।
// कोड: 'echs', 'rghs', 'cghs', 'ayushman-maa', 'esic', 'tpa'
export const activeSchemes = [];

// degree: 'MBBS, MS (Ortho)', reg: 'RMC 12345', experience: ['12 वर्ष', '12 years'],
// opd: ['सोम से शनि, सुबह 10 से दोपहर 2', 'Mon to Sat, 10 am to 2 pm']
// also: 'haematology' = वही डॉक्टर जिस दूसरे विभाग में भी देखते हैं (ज़रूरी नहीं)
// फ़ोटो: images/doctors/<slug>.jpg
export const doctors = [
  { slug: 'dr-d-p-choudhary', name: ['डॉ. डी. पी. चौधरी', 'Dr. D. P. Choudhary'], dept: 'orthopaedics',
    speciality: ['हड्डी रोग', 'Orthopaedics'], degree: null, reg: null, experience: null, opd: null },
  { slug: 'dr-sanjeev-choudhary', name: ['डॉ. संजीव चौधरी', 'Dr. Sanjeev Choudhary'], dept: 'orthopaedics',
    speciality: ['हड्डी रोग', 'Orthopaedics'], degree: null, reg: null, experience: null, opd: null },
  { slug: 'dr-sapna-kaswan', name: ['डॉ. सपना कस्वां', 'Dr. Sapna Kaswan'], dept: 'gynaecology-obstetrics',
    speciality: ['स्त्री एवं प्रसूति रोग', 'Obstetrics & Gynaecology'], degree: null, reg: null, experience: null, opd: null },
  { slug: 'dr-mahesh-rao', name: ['डॉ. महेश राव', 'Dr. Mahesh Rao'], dept: 'general-surgery',
    speciality: ['जनरल सर्जरी', 'General Surgery'], degree: null, reg: null, experience: null, opd: null },
  { slug: 'dr-rakesh-ola', name: ['डॉ. राकेश ओला', 'Dr. Rakesh Ola'], dept: 'cardiology',
    speciality: ['हृदय रोग', 'Cardiology'], degree: null, reg: null, experience: null, opd: null },
  { slug: 'dr-m-d-kajla', name: ['डॉ. एम. डी. काजला', 'Dr. M. D. Kajla'], dept: 'physiotherapy',
    speciality: ['फ़िज़ियोथेरेपी', 'Physiotherapy'], degree: null, reg: null, experience: null, opd: null },
  { slug: 'dr-rakesh-choudhary', name: ['डॉ. राकेश चौधरी', 'Dr. Rakesh Choudhary'], dept: 'general-medicine', also: 'haematology',
    speciality: ['जनरल मेडिसिन और रक्त रोग', 'General Medicine & Haematology'], degree: null, reg: null, experience: null, opd: null },
];

// { name: ['..','..'], price: '₹999', tests: [['..','..'], ...] }
export const packages = [];

// Google के असली रिव्यू, शब्दशः: { name: 'नाम', rating: 5, text: '...', date: 'जून 2026' }
export const reviews = [];

// images/gallery/ में रखी फ़ोटो: { file: 'reception.jpg', caption: ['रिसेप्शन', 'Reception'] }
export const gallery = [];

// पहली स्क्रीन की फ़ोटो: images/hero.jpg (खड़ी या चौकोर, कम से कम 1000px चौड़ी)
export const heroAlt = ['Noble Care Hospital, सीकर की इमारत', 'Noble Care Hospital building, Sikar'];
