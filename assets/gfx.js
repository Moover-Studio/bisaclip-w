// Template grafik bersama (editor AI clip & editor manual): definisi template + penggambar canvas → PNG overlay.
// Butuh @font-face "Clip …" / "ClipW …" di halaman (lihat sub_font_faces() di subtitles.php) dan ic() dari common.js tidak diperlukan.
/* ---------- Template grafik (judul berita ala clipper): digambar di canvas jadi PNG, dipakai sebagai media overlay ---------- */
const GFX = {
  hook: { name: 'Default', cat: 'Teks hook', label: '', text: 'Kalimat pembuka yang bikin penasaran',
    c1: '#FFFFFF', c2: '#FFFFFF', c3: '#111111', cn: [null, 'Kotak', 'Teks'], noLabel: true },
  hook_dark: { name: 'Gelap', cat: 'Teks hook', label: '', text: 'Kalimat pembuka yang bikin penasaran',
    c1: '#FFFFFF', c2: '#111318', c3: '#FFFFFF', cn: [null, 'Kotak', 'Teks'], noLabel: true },
  hook_yellow: { name: 'Kuning', cat: 'Teks hook', label: '', text: 'Kalimat pembuka yang bikin penasaran',
    c1: '#FFFFFF', c2: '#FFD43B', c3: '#111111', cn: [null, 'Kotak', 'Teks'], noLabel: true },
  hook_red: { name: 'Merah', cat: 'Teks hook', label: '', text: 'Kalimat pembuka yang bikin penasaran',
    c1: '#FFFFFF', c2: '#E3262E', c3: '#FFFFFF', cn: [null, 'Kotak', 'Teks'], noLabel: true },
  hook_grad: { name: 'Gradasi', cat: 'Teks hook', label: '', text: 'Kalimat pembuka yang bikin penasaran',
    c1: '#003A8C', c2: '#2F7BF0', c3: '#FFFFFF', cn: ['Gradasi', 'Kotak', 'Teks'], noLabel: true },
  hook_outline: { name: 'Outline', cat: 'Teks hook', label: '', text: 'Kalimat pembuka yang bikin penasaran',
    c1: '#FFFFFF', c2: '#000000', c3: '#FFFFFF', cn: [null, 'Garis', 'Teks'], noLabel: true },
  // Teks polos (menu Teks editor manual; seperti Judul / Teks biasa / Teks kotak di editor clip): kanvas selebar teks.
  // c1 teks, c2 garis tepi (Judul & Teks biasa) atau kotak (Teks kotak). hidden: tidak tampil di daftar Grafik
  txt_title: { cat: 'Teks', name: 'Judul', label: '', text: 'Judul di sini', c1: '#FFFFFF', c2: '#000000', c3: '#FFFFFF', cn: ['Teks', 'Garis tepi'], noLabel: true, hidden: true, hi: '#FFD43B',
    plain: { fs: 96, w: 800, fam: 'Montserrat', sw: 8 } },
  txt_body: { cat: 'Teks', name: 'Teks biasa', label: '', text: 'Tulis teks di sini', c1: '#FFFFFF', c2: '#000000', c3: '#FFFFFF', cn: ['Teks', 'Garis tepi'], noLabel: true, hidden: true, hi: '#FFD43B',
    plain: { fs: 60, w: 500, fam: 'Inter', sw: 5 } },
  txt_box: { cat: 'Teks', name: 'Teks kotak', label: '', text: 'Teks kotak', c1: '#111111', c2: '#FFFFFF', c3: '#FFFFFF', cn: ['Teks', 'Kotak'], noLabel: true, hidden: true, hi: '#E3262E',
    plain: { fs: 56, w: 700, fam: 'Inter', box: true } },
  clipnews: { cat: 'Grafik news', name: 'Clip News', label: 'Clip News', text: 'INDONESIA GAWAT DARURAT! KEUANGAN NEGARA HAMPIR HABIS, TERNYATA INI PENYEBABNYA!',
    c1: '#E5432E', c2: '#FFFFFF', c3: '#111111', cn: ['Label', 'Kotak', 'Teks'] },
  news: { cat: 'Grafik news', name: 'News', label: 'NEWS', text: 'DETIK-DETIK BOCAH BAKAR RUMPUT KERING DI KALIMANTAN, HITUNGAN MENIT API LANGSUNG MEMBESAR',
    c1: '#E0312B', c2: '#0B0B0B', c3: '#FFFFFF', cn: ['Label', 'Kotak', 'Teks'] },
  viral: { cat: 'Grafik news', name: 'Viral', label: '#VIRALIN', text: 'Detik-detik Dua Mobil Tabrakan Adu Banteng, Sopir Sempat Terjepit',
    c1: '#1F4FB5', c2: '#F4D53A', c3: '#161616', cn: ['Label', 'Kotak', 'Teks'] },
  breaking: { cat: 'Grafik news', name: 'Breaking', label: 'BREAKING NEWS', text: 'Harga Emas Hari Ini Tembus Rekor Tertinggi Sepanjang Sejarah',
    c1: '#FFFFFF', c2: '#D72C2C', c3: '#FFFFFF', cn: ['Label', 'Kotak', 'Teks'] },
  // Banner judul selebar layar: pita + kartu bergaris + label. c1 kartu & pita, c2 garis, c3 judul, c4 latar label, c5 teks label
  ...Object.fromEntries([
    ['banner', 'Merah', '#A8383A', '#FFFFFF', '#FFFFFF', '#A8383A', '#FFFFFF'],
    ['banner_blue', 'Biru', '#1E4FB8', '#FFFFFF', '#FFFFFF', '#FFD43B', '#111111'],
    ['banner_dark', 'Gelap', '#15171C', '#FFD43B', '#FFFFFF', '#FFD43B', '#111111'],
    ['banner_yellow', 'Kuning', '#FFD43B', '#111111', '#111111', '#111111', '#FFD43B'],
    ['banner_white', 'Putih', '#FFFFFF', '#E0312B', '#111111', '#E0312B', '#FFFFFF'],
    ['banner_square', 'Tegas', '#D72C2C', '#FFFFFF', '#FFFFFF', '#111111', '#FFFFFF'],
    ['banner_pill', 'Kapsul', '#0F766E', '#FFFFFF', '#FFFFFF', '#FFFFFF', '#0F766E'],
  ].map(([k, name, c1, c2, c3, c4, c5]) => [k, { cat: 'Banner judul', name, label: 'clipper4fame', text: 'Ngobrol Bareng Radit, Mas Tepe Malah Liat Jam?',
    c1, c2, c3, c4, c5, cn: ['Kartu & pita', 'Garis', 'Judul', 'Latar label', 'Teks label'], full: true }])),
  // Kartu kutipan: kartu bergaris tebal + bayangan blok berwarna (kiri-bawah), lencana tanda kutip (kanan atas),
  // teks tebal rapat dengan kata sorotan (*kata*), garis titik-titik & baris sumber. c1 aksen/sorotan, c2 kartu, c3 teks
  ...Object.fromEntries([
    ['quote', 'Merah', '#E8402E', '#FFFFFF', '#111111'],
    ['quote_dark', 'Gelap', '#FFC400', '#15171C', '#FFFFFF'],
    ['quote_blue', 'Biru', '#2F7BF0', '#FFFFFF', '#111111'],
    ['quote_yellow', 'Kuning', '#D72C2C', '#FFD43B', '#111111'],
  ].map(([k, name, c1, c2, c3]) => [k, { cat: 'Kartu kutipan', name, label: '🎬 Judul Film: Subjudul',
    text: 'Siapa sangka, *sahabat sendiri* yang jadi *dalang semuanya*… persahabatan mereka sampai hancur 😱',
    c1, c2, c3, cn: ['Aksen & sorotan', 'Kartu', 'Teks'], rich: true }])),
  // Kartu tab: kotak berwarna bergaris putih tebal + tab label di pojok kiri atas (kata pertama di tab putih, sisanya di bawahnya).
  // c1 kotak, c2 garis & tab, c3 teks. Template khas brand: Brand kit "Lucu Terus" (2e641f11) & "Bahas Terus" (6244458d).
  ...Object.fromEntries([
    ['tab_orange', '2e641f11', 'LUCU TERUS', '#E46E34'],
    ['tab_blue', '6244458d', 'Bahas Terus', '#0D28AE'],
  ].map(([k, brand, label, c1]) => [k, { cat: 'Kartu tab', brand, name: 'Kartu tab', label, text: 'Tulis judul atau kalimat hook kamu di sini',
    c1, c2: '#FFFFFF', c3: '#FFFFFF', cn: ['Kotak', 'Garis & tab', 'Teks'], bw: true }])),
  // Kotak sumber (pola sb): kotak persegi tanpa sudut bulat, judul Poppins rata kiri, baris sumber kecil di bawahnya (label).
  // c1 kotak, c2 teks, c3 aksen (blok di belakang kotak, menyembul acc px di kanan & bawah). Ukuran per brand di sb:
  // fs/lh judul, top = jarak atas ke garis dasar baris pertama (tanpa tinggi huruf), gap/sf/bot = jarak & ukuran baris sumber
  bk_sudutgaya: { cat: 'Kotak sumber', brand: '4e9a03c0', name: 'Kotak sumber', label: 'Source:', labelName: 'Sumber',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#2E2E2E', c2: '#F7FF00', cn: ['Kotak', 'Teks'], hi: '#FFFFFF',
    sb: { fs: 52, lh: 62, top: 70, gap: 64, sf: 22, bot: 46, pad: 46 } },
  bk_ruanghealing: { cat: 'Kotak sumber', brand: 'c6ad4d26', name: 'Kotak sumber', label: 'Source:', labelName: 'Sumber',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#1D1D1D', c2: '#FFFFFF', c3: '#FFFFFF', cn: ['Kotak', 'Teks', 'Aksen'], hi: '#FFD43B',
    sb: { fs: 64, lh: 76, top: 47, gap: 38, sf: 20, bot: 50, pad: 49, acc: 11 } },
  // Daily Vibez: kotak hijau limau bersudut bulat (r), judul biru Poppins 700
  bk_dailyvibez: { cat: 'Kotak sumber', brand: 'bc90b468', name: 'Kotak bulat', label: 'Source:', labelName: 'Sumber',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#96FF00', c2: '#0078FF', cn: ['Kotak', 'Teks'], hi: '#111111',
    sb: { fs: 66, lh: 80, top: 45, gap: 34, sf: 20, bot: 46, pad: 50, r: 53, w: 600 } },
  // Daily Pleasure: kotak merah, bintang biru baling-baling di pojok kiri atas + nama akun (label) di tepi atas kotak,
  // baris "Film:" tipis (isian src). c3 bintang
  bk_dailypleasure: { cat: 'Kotak sumber', brand: '5616555e', name: 'Kotak bintang', label: 'Daily Pleasure', labelName: 'Nama akun', src: 'Film:',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#FF0607', c2: '#FFFFFF', c3: '#0078FF', cn: ['Kotak', 'Teks', 'Bintang'], hi: '#FFD43B',
    sb: { fs: 67, lh: 80, top: 80, gap: 53, sf: 21, sw: 400, bot: 21, pad: 58, star: { pts: [[47,-47], [18,-18], [34,1], [-9,-4], [4,33], [31,25], [2,60], [44,67], [52,40], [68,83], [99,48], [80,30], [125,33], [114,-3], [88,7], [112,-28], [69,-34], [62,-9]], ox: 9, oy: 48 }, lab: { x: 57, y: 28, f: 28 } } },
  // The Buzzdit: kotak merah selebar desain, sudut kanan atas melengkung besar (r = [kiri atas, kanan atas, kanan bawah, kiri bawah])
  bk_buzzdit: { cat: 'Kotak sumber', brand: '0746478a', name: 'Kotak lengkung', label: 'Source:', labelName: 'Sumber',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#EE0000', c2: '#FFFFFF', cn: ['Kotak', 'Teks'], hi: '#FFD43B',
    sb: { fs: 56, lh: 68, top: 108, gap: 82, sf: 20, bot: 25, pad: 30, r: [0, 121, 0, 0] } },
  // trendloop: kotak biru, tag nama akun jajaran genjang bergradasi oranye→kuning (S.ptag) menumpuk di tepi atas kotak.
  // c3 = warna tag (gradasi ke g2 selama warna bawaan)
  bk_trendloop: { cat: 'Kotak sumber', brand: '965b5474', name: 'Kotak tag', label: 'trendloop', labelName: 'Nama akun', src: 'Source:',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#0048FF', c2: '#FFFFFF', c3: '#FA9722', cn: ['Kotak', 'Teks', 'Tag'], hi: '#FFD43B',
    sb: { fs: 48, lh: 58, top: 70, gap: 36, sf: 20, bot: 29, pad: 51, w: 500, ptag: { x: 28, up: 27, h: 53, sl: 8, f: 37, pl: 19, pr: 27, ty: 37, g2: '#FACB23' } } },
  // Next Up Daily: kotak hitam bersudut bulat kecuali kiri bawah
  bk_nextupdaily: { cat: 'Kotak sumber', brand: 'be5bf1cf', name: 'Kotak gelap', label: 'Source:', labelName: 'Sumber',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#111111', c2: '#FFFFFF', cn: ['Kotak', 'Teks'], hi: '#FFD43B',
    sb: { fs: 52, lh: 62, top: 62, gap: 50, sf: 20, bot: 46, pad: 25, r: [49, 49, 49, 0] } },
  // DAYBRIEF.ID: kotak kuning bulat, tag nama akun gelap di tengah atas (S.ctag, huruf ramping) menumpuk di tepi atas kotak
  bk_daybrief: { cat: 'Kotak sumber', brand: '791b711d', name: 'Kotak tag tengah', label: 'DAYBRIEF.ID', labelName: 'Nama akun', src: 'Source:',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#FFF701', c2: '#2E2E2E', c3: '#2E2E2E', cn: ['Kotak', 'Teks', 'Tag'], hi: '#E3262E',
    sb: { fs: 52, lh: 62, top: 93, gap: 34, sf: 20, bot: 31, pad: 24, r: 49, w: 500,
      ctag: { up: 44, h: 97, f: 104, px: 11, ty: 84, r: [0, 0, 13, 0], font: '"Clip Bebas Neue", "Clip Oswald", sans-serif', tc: '#FFFFFF' } } },
  // beatverse: kotak oranye bulat; tanda "b" (cakram oranye menyembul + cincin, titik & tangkai gelap) + nama akun putih (S.mark & S.lab).
  // Warna tanda mengikuti kunci warna template: 'c1' kotak, 'c2' teks, 'c3' nama akun
  bk_beatverse: { cat: 'Kotak sumber', brand: 'cd5099e7', name: 'Kotak lencana', label: 'beatverse', labelName: 'Nama akun', src: 'Source:',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#FF5505', c2: '#202020', c3: '#FFFFFF', cn: ['Kotak', 'Teks', 'Nama akun'], hi: '#FFFFFF',
    sb: { fs: 51, lh: 62, top: 114, gap: 41, sf: 20, bot: 52, pad: 31, r: 49, w: 700, ox: 5, oy: 44,
      // cakram oranye, cincin gelap, lubang oranye, celah tangkai oranye (kiri atas), titik gelap
      mark: [{ k: 'circle', x: 63, y: 25, r: 68, fill: 'c1' }, { k: 'circle', x: 64, y: 26, r: 52, fill: 'c2' }, { k: 'circle', x: 64, y: 26, r: 35, fill: 'c1' },
        { k: 'box', x: 28, y: -27, w: 19, h: 53, r: 0, fill: 'c1' }, { k: 'circle', x: 64, y: 26, r: 17, fill: 'c2' }],
      lab: { x: 101, y: 36, f: 28, w1: 700, w2: 700, col: 'c3' } } },
  // Daily Spill: kotak putih selebar desain; tanda "D" tiga bilah miring (dari desain) + nama akun dua baris (kata pertama tebal)
  bk_dailyspill: { cat: 'Kotak sumber', brand: '84945b09', name: 'Kotak hijau', label: 'Daily Spill', labelName: 'Nama akun', src: 'Source:',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#96FF00', c2: '#343434', cn: ['Kotak', 'Teks'], hi: '#E3262E',
    sb: { fs: 56, lh: 68, top: 125, gap: 65, sf: 20, bot: 25, pad: 28, mark: [{ k: 'poly', pts: [[44.7,33.5],[45.1,34.0],[85.7,33.9],[82.2,28.6],[76.9,24.3],[70.8,21.7],[62.8,20.8],[50.6,21.1]], fill: 'c2' }, { k: 'poly', pts: [[50.8,51.1],[51.1,52.2],[87.8,52.1],[89.0,47.8],[88.8,40.6],[87.6,38.6],[57.1,38.6]], fill: 'c2' }, { k: 'poly', pts: [[27.6,69.7],[70.1,69.7],[75.0,68.1],[79.2,65.6],[82.9,61.9],[85.7,57.4],[33.9,57.2]], fill: 'c2' }],
      lab: { x: 94, y: 40, f: 23, w1: 700, w2: 400, nl: 21, col: 'c2' } } },
  // popgroove: kotak selebar desain bergradasi tegak koral→peach→krem (S.stops, selama warna kotak bawaan), wordmark + tagline (S.sub)
  bk_popgroove: { cat: 'Kotak sumber', brand: '80316630', name: 'Kotak gradasi', label: 'popgroove', labelName: 'Nama akun', src: 'Source:',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#FD7C5C', c2: '#111111', cn: ['Kotak', 'Teks'], hi: '#FFFFFF',
    sb: { fs: 56, lh: 68, top: 117, gap: 98, sf: 20, bot: 21, pad: 56, w: 700, stops: ['#FD7C5C', '#FDAC77', '#F5F8DD'],
      lab: { x: 56, y: 52, f: 32, w1: 800, w2: 800, col: 'c2' }, sub: { t: 'Talk About Music & Stuff.', x: 73, y: 72, f: 12, w: 500 } } },
  // audio sphere: kotak putih + aksen oranye kanan & bawah (acc), ikon speaker + wordmark oranye (kata pertama medium)
  bk_audiosphere: { cat: 'Kotak sumber', brand: '1b3eb0fb', name: 'Kotak aksen', label: 'audio sphere', labelName: 'Nama akun', src: 'Source:',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#FFFFFF', c2: '#202020', c3: '#E75033', cn: ['Kotak', 'Teks', 'Aksen & nama'], hi: '#E75033',
    sb: { fs: 56, lh: 68, top: 120, gap: 72, sf: 20, bot: 36, pad: 56, w: 700, acc: 11, mark: [{ k: 'poly', pts: [[77.6,29.3],[74.3,29.6],[70.4,31.1],[66.7,34.3],[64.6,37.2],[63.9,36.9],[64.0,32.1],[63.3,31.9],[60.6,33.9],[57.8,37.2],[56.1,41.4],[56.2,46.7],[58.6,51.7],[63.2,55.7],[64.0,55.6],[63.9,50.3],[64.6,49.9],[66.7,52.9],[69.6,55.6],[73.3,57.4],[77.8,57.8]], fill: 'c3' }],
      lab: { x: 81, y: 53, f: 41, w1: 500, w2: 700, col: 'c3' } } },
  // reff room: kotak putih bulat, judul & sumber pink
  bk_reffroom: { cat: 'Kotak sumber', brand: 'b935f85f', name: 'Kotak putih bulat', label: 'Source:', labelName: 'Sumber',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#FFFFFF', c2: '#FF0084', cn: ['Kotak', 'Teks'], hi: '#111111',
    sb: { fs: 55, lh: 66, top: 70, gap: 75, sf: 20, sw: 500, bot: 54, pad: 54, pr: 150, r: 49, w: 700 } },
  // SOUND SPILL: kotak merah bulat bergradasi mendatar, kapsul putih di tengah atas berisi logo bulat + nama akun + tagline merah
  bk_soundspill: { cat: 'Kotak sumber', brand: '4f43d6cc', name: 'Kotak kapsul', label: 'SOUND SPILL', labelName: 'Nama akun', src: 'Source:',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#E74129', c2: '#FFFFFF', c3: '#E21B14', cn: ['Kotak', 'Teks', 'Logo & nama'], hi: '#FFD43B',
    sb: { fs: 52, lh: 62, top: 103, gap: 48, sf: 20, bot: 56, pad: 34, r: 49, w: 500, oy: 32, hstops: ['#E74129', '#E20403'],
      mark: [{ k: 'box', x: 318, y: -32, w: 265, h: 85, r: 42.5, fill: '#FFFFFF' }, { k: 'poly', pts: [[370.5,-19.3],[363.6,-18.2],[357.4,-15.7],[353.2,-12.7],[348.6,-8.3],[345.4,-3.8],[342.9,2.2],[341.8,8.3],[341.8,14.4],[343.7,22.3],[344.4,22.4],[347.2,20.1],[348.5,17.9],[352.9,1.3],[354.7,-1.3],[368.3,-14.8],[369.9,-14.2],[371.1,-11.4],[376.0,-14.4],[377.3,-14.2],[377.9,-11.1],[376.9,-8.2],[367.1,-1.6],[364.9,1.5],[364.2,4.5],[364.5,18.9],[365.5,19.0],[375.0,13.9],[375.9,15.1],[375.3,20.5],[371.6,23.6],[352.9,34.4],[355.4,36.8],[361.5,39.8],[367.0,41.3],[372.7,41.7],[378.2,41.1],[385.8,38.5],[391.3,35.0],[395.4,31.0],[398.4,26.8],[400.9,21.4],[402.2,16.4],[402.5,9.8],[401.4,2.1],[400.8,1.8],[397.4,5.9],[393.5,21.2],[391.8,24.3],[389.6,26.4],[370.3,37.6],[368.9,37.6],[368.1,36.0],[369.1,31.8],[380.1,24.0],[382.0,18.7],[381.9,4.8],[380.7,4.4],[371.2,9.7],[370.2,7.9],[370.6,3.4],[373.1,0.7],[393.0,-10.7],[389.6,-13.9],[383.4,-17.3],[376.6,-19.0]], fill: 'c3' }],
      lab: { x: 422, y: 9, f: 20, w1: 700, w2: 700, col: 'c3' }, sub: { t: 'Music Media & Culture', x: 422, y: 26, f: 12, w: 500 } } },
  // TEMPONESIA: kotak kuning selebar desain (kiri atas siku), kubah setengah lingkaran di kiri atas berisi not musik + nama akun + tagline di tengah
  bk_temponesia: { cat: 'Kotak sumber', brand: 'c116a81c', name: 'Kotak kubah', label: 'TEMPONESIA', labelName: 'Nama akun', src: 'Source:',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#F9E224', c2: '#282828', cn: ['Kotak', 'Teks'], hi: '#E3262E',
    sb: { fs: 48, lh: 58, top: 96, gap: 62, sf: 20, bot: 36, pad: 51, w: 500, oy: 104, r: [0, 21, 21, 21],
      mark: [{ k: 'circle', x: 114.6, y: 10.4, r: 114.6, fill: 'c1' }, { k: 'poly', pts: [[83.5,-47.8],[83.5,-46.5],[86.8,-41.9],[103.3,-22.6],[105.6,-17.1],[105.0,-13.6],[103.1,-11.5],[101.9,-11.5],[100.7,-12.6],[99.9,-17.9],[96.9,-20.4],[93.2,-19.7],[88.8,-15.8],[85.3,-10.7],[82.8,-4.0],[82.8,3.1],[83.5,5.0],[85.4,7.1],[88.5,7.2],[91.4,4.3],[92.1,2.1],[92.5,-5.3],[94.7,-8.5],[96.0,-8.8],[97.4,-7.9],[99.4,-2.6],[100.6,-2.1],[102.9,-2.2],[105.1,-3.2],[107.2,-5.3],[110.6,-12.6],[111.4,-16.1],[110.7,-19.7],[98.1,-35.1],[98.3,-36.1],[111.7,-33.2],[120.8,-17.2],[127.4,-13.6],[126.7,-9.0],[120.0,2.2],[120.1,5.1],[121.1,6.4],[124.9,7.8],[128.5,7.8],[134.2,6.4],[139.4,3.2],[144.6,-2.1],[147.2,-7.9],[147.2,-12.1],[146.2,-14.0],[143.5,-15.6],[141.2,-15.1],[139.2,-14.0],[133.9,-8.9],[132.9,-8.8],[133.9,-12.8],[133.1,-16.1],[130.3,-18.8],[124.6,-20.7],[123.2,-22.1],[111.9,-43.2],[90.7,-47.4]], fill: 'c2' }],
      lab: { x: 114.6, y: 35, f: 17.5, w1: 800, w2: 800, col: 'c2', align: 'center' }, sub: { t: 'Music Media Zine', x: 114.6, y: 47.5, f: 10, w: 500, align: 'center' } } },
  // BEDA BEAT: kotak gelap bulat, judul & sumber ungu; tanda not + "BEDA BEAT" ungu berbingkai gelap (stiker) di kiri atas
  bk_bedabeat: { cat: 'Kotak sumber', brand: 'c2a966da', name: 'Kotak stiker', label: 'Source:', labelName: 'Sumber',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#202020', c2: '#9C32FF', cn: ['Kotak', 'Teks & tanda'], hi: '#FFFFFF',
    sb: { fs: 51, lh: 62, top: 103, gap: 54, sf: 20, bot: 50, pad: 32, r: 44, w: 700, oy: 80,
      mark: [{ k: 'poly', pts: [[-3.1,-52.6],[-2.8,-40.7],[7.8,-15.7],[1.3,-4.4],[-1.8,5.9],[-1.5,24.3],[3.8,38.6],[7.7,44.1],[19.4,54.3],[32.4,60.0],[64.4,70.0],[98.3,70.0],[104.5,66.6],[111.2,60.1],[144.4,60.3],[150.4,59.2],[155.8,60.3],[206.6,60.3],[212.6,59.1],[217.5,56.0],[226.4,60.1],[264.8,60.0],[270.1,57.9],[275.0,53.3],[277.6,47.4],[277.9,36.1],[285.8,32.1],[289.2,28.0],[290.8,24.0],[291.1,8.4],[287.1,0.1],[283.4,-3.0],[277.2,-5.2],[250.0,-5.3],[235.0,-39.7],[230.7,-44.6],[225.1,-47.4],[200.6,-47.8],[194.4,-45.6],[190.3,-42.2],[180.7,-46.5],[172.4,-47.8],[105.9,-47.8],[96.8,-55.7],[88.3,-60.1],[26.2,-79.1],[19.1,-77.9],[14.4,-74.9],[11.0,-70.8],[9.0,-64.4],[1.9,-60.7],[-1.5,-56.6]], fill: 'c1' }, { k: 'poly', pts: [[237.5,10.7],[237.5,20.3],[249.7,20.7],[249.7,44.0],[261.6,44.3],[261.9,21.6],[263.3,20.3],[275.0,20.3],[275.3,11.0]], fill: 'c2' }, { k: 'poly', pts: [[194.6,42.9],[194.9,44.3],[206.6,44.3],[210.0,38.1],[211.7,38.9],[212.6,38.1],[226.1,38.1],[228.3,42.1],[228.6,44.3],[241.5,44.0],[239.7,40.4],[239.7,38.5],[236.2,32.4],[236.2,30.5],[233.5,26.2],[231.7,19.8],[229.1,15.5],[229.1,13.6],[227.0,10.7],[209.1,10.7],[205.2,17.2],[203.5,23.5],[200.8,27.8],[200.8,29.8],[198.1,34.1],[198.1,36.0]], holes: [[[218.3,19.4],[219.4,23.5],[222.1,27.8],[222.1,29.8],[213.5,30.2],[213.1,28.7],[215.7,24.4],[215.7,22.5]]], fill: 'c2' }, { k: 'poly', pts: [[155.5,11.0],[155.8,44.3],[191.8,44.0],[191.8,35.8],[190.6,34.6],[170.0,34.6],[169.1,35.5],[167.8,34.2],[168.2,31.8],[190.6,31.8],[190.6,23.1],[168.2,23.1],[167.8,19.8],[191.5,19.4],[191.5,10.7]], fill: 'c2' }, { k: 'poly', pts: [[111.9,9.9],[112.2,44.3],[144.4,44.3],[147.9,42.5],[150.0,40.4],[150.9,38.6],[150.9,32.3],[147.9,28.4],[144.7,27.2],[146.9,24.7],[148.2,24.4],[149.1,22.7],[149.1,15.4],[147.0,12.4],[143.5,10.7],[113.1,10.7]], holes: [[[124.2,32.3],[125.6,30.9],[126.5,31.8],[138.2,31.8],[138.6,34.2],[137.3,35.5],[124.7,35.5]],[[124.2,19.8],[136.4,19.4],[136.8,22.7],[124.7,23.1]]], fill: 'c2' }, { k: 'poly', pts: [[187.5,2.1],[188.1,2.7],[200.3,2.5],[203.8,-3.7],[219.9,-3.7],[223.3,2.5],[235.0,2.5],[235.3,1.2],[232.6,-3.1],[231.7,-7.7],[228.2,-13.8],[228.2,-15.7],[225.5,-20.0],[225.5,-21.9],[222.9,-26.2],[222.9,-28.1],[221.1,-31.7],[202.9,-32.0],[201.7,-30.8],[201.7,-28.9],[196.3,-18.4],[196.3,-16.4],[193.7,-12.1],[193.7,-10.2],[191.0,-5.9],[191.0,-4.0]], holes: [[[212.0,-22.4],[215.0,-16.6],[215.9,-12.0],[207.3,-11.5],[206.9,-13.0],[210.4,-19.1],[210.4,-21.0]]], fill: 'c2' }, { k: 'poly', pts: [[147.5,-30.8],[147.8,2.5],[172.8,2.5],[173.5,1.6],[177.2,1.6],[178.0,0.7],[181.7,-0.1],[186.4,-4.9],[188.2,-8.4],[188.2,-12.1],[189.1,-12.9],[188.2,-21.0],[185.5,-24.4],[185.5,-25.5],[180.8,-29.3],[177.1,-30.2],[176.4,-31.1],[170.9,-31.1],[170.1,-32.0],[148.7,-32.0]], holes: [[[159.8,-21.0],[171.0,-21.5],[171.8,-20.6],[173.7,-20.6],[175.9,-18.4],[175.9,-16.4],[176.8,-15.7],[175.9,-11.1],[171.9,-8.0],[160.2,-8.0]]], fill: 'c2' }, { k: 'poly', pts: [[107.5,-31.7],[107.8,2.5],[142.9,2.2],[142.6,-7.1],[119.8,-7.6],[120.2,-10.8],[142.9,-11.1],[142.6,-18.7],[119.8,-19.1],[120.2,-22.4],[142.6,-22.4],[143.8,-24.4],[142.9,-25.3],[142.6,-32.0]], fill: 'c2' }, { k: 'poly', pts: [[25.2,-63.1],[24.9,-59.1],[27.5,-54.8],[27.5,-52.9],[30.2,-48.6],[30.2,-46.6],[32.3,-43.7],[38.6,-41.9],[39.4,-41.0],[41.3,-41.0],[42.1,-40.1],[44.9,-40.1],[45.6,-39.2],[47.5,-39.2],[48.3,-38.4],[50.2,-38.4],[50.9,-37.5],[52.9,-37.5],[53.6,-36.6],[55.5,-36.6],[61.6,-33.9],[64.4,-33.9],[65.2,-33.0],[67.1,-33.0],[73.1,-30.4],[79.5,-30.4],[80.0,-27.1],[75.1,-22.2],[71.4,-21.3],[70.6,-20.4],[64.3,-20.4],[63.5,-21.3],[58.0,-22.2],[57.3,-23.1],[55.4,-23.1],[49.3,-25.8],[47.1,-25.5],[47.1,-22.7],[49.8,-18.4],[49.8,-16.4],[51.5,-13.9],[51.5,-12.0],[54.2,-7.7],[54.2,-5.8],[56.9,-1.5],[56.9,0.4],[58.6,3.0],[58.6,4.9],[60.4,8.3],[60.4,15.5],[57.7,21.8],[52.0,27.5],[48.4,29.3],[41.2,29.3],[35.8,26.7],[32.7,23.5],[30.1,18.2],[30.1,11.0],[32.7,4.7],[36.7,0.7],[42.9,-1.9],[47.5,-1.9],[48.7,-3.3],[46.1,-7.6],[46.1,-9.5],[43.4,-13.8],[43.4,-15.7],[40.7,-20.0],[40.7,-21.9],[38.9,-24.4],[38.9,-26.4],[36.3,-30.7],[36.3,-32.6],[33.6,-36.9],[33.6,-38.8],[31.8,-42.3],[28.9,-44.4],[26.9,-44.4],[23.5,-46.2],[20.7,-46.2],[18.2,-48.0],[12.7,-48.9],[12.4,-45.8],[14.2,-43.2],[16.0,-36.9],[18.7,-32.6],[20.4,-26.2],[24.0,-20.1],[24.0,-18.2],[26.7,-13.9],[26.7,-12.0],[18.7,-3.3],[16.0,2.1],[15.1,6.7],[14.2,7.4],[14.2,20.9],[15.1,21.6],[15.1,24.4],[17.8,30.7],[25.2,38.9],[31.4,42.5],[33.3,42.5],[38.5,45.2],[41.3,45.2],[42.1,46.1],[44.0,46.1],[44.7,46.9],[46.6,46.9],[47.4,47.8],[49.3,47.8],[55.4,50.5],[58.2,50.5],[58.9,51.4],[60.9,51.4],[61.6,52.3],[63.5,52.3],[64.3,53.2],[66.2,53.2],[72.3,55.8],[75.1,55.8],[75.8,56.7],[78.6,56.7],[79.4,57.6],[85.7,57.6],[86.5,56.7],[89.3,56.7],[94.6,54.0],[102.9,44.9],[104.7,38.5],[105.6,37.8],[105.6,34.1],[106.5,33.3],[105.6,22.5],[102.9,16.3],[96.4,8.9],[95.4,8.9],[92.3,5.8],[92.3,3.8],[97.6,-2.2],[100.2,-8.4],[100.2,-11.3],[101.1,-12.0],[101.1,-22.8],[100.2,-23.5],[98.5,-30.8],[96.7,-32.4],[95.8,-35.2],[91.1,-40.0],[90.0,-40.0],[87.5,-42.6],[82.2,-45.3],[79.4,-45.3],[76.9,-47.1],[74.0,-47.1],[73.3,-48.0],[71.4,-48.0],[70.6,-48.9],[68.7,-48.9],[62.6,-51.5],[59.8,-51.5],[59.1,-52.4],[57.2,-52.4],[56.4,-53.3],[54.5,-53.3],[53.8,-54.2],[51.8,-54.2],[45.8,-56.9],[42.9,-56.9],[42.2,-57.7],[40.3,-57.7],[39.5,-58.6],[37.6,-58.6],[36.9,-59.5],[34.9,-59.5],[34.2,-60.4],[32.3,-60.4],[31.5,-61.3]], fill: 'c2' }] } },
  // Genretika: kotak biru bulat, judul & sumber cyan (logo di tengah atas layar)
  bk_genretika: { cat: 'Kotak sumber', brand: 'f4e139e7', name: 'Kotak biru bulat', label: 'Source:', labelName: 'Sumber',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#024DF4', c2: '#00FDFD', cn: ['Kotak', 'Teks'], hi: '#FFFFFF',
    sb: { fs: 51, lh: 62, top: 76, gap: 82, sf: 20, bot: 51, pad: 32, r: 44, w: 700 } },
  // KABAR MUSIK: kotak oranye siku dengan ekor runcing di kiri bawah, di atas pita hijau selebar desain
  bk_kabarmusik: { cat: 'Kotak sumber', brand: 'd7a2a45b', name: 'Kotak ekor', label: 'Source:', labelName: 'Sumber',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#FE5E00', c2: '#FFFFFF', c3: '#90FF00', cn: ['Kotak', 'Teks', 'Pita'], hi: '#90FF00',
    sb: { fs: 51, lh: 62, top: 30, gap: 41, sf: 20, bot: 60, pad: 42, pr: 140, w: 500, below: 77,
      mark: [{ k: 'box', b: 1, under: 1, x: -18, y: -179, w: 936, h: 256, r: 0, fill: 'c3' },
        { k: 'poly', b: 1, pts: [[-0.5, -60], [-0.5, 0.5], [66, 0.5]], fill: 'c3' }, { k: 'poly', b: 1, pts: [[65, -1], [125, 54], [185, -1]], fill: 'c1' }] } },
  // nada alternatif: kotak gelap + aksen cyan kanan & bawah, ikon gelombang + "nada" tebal "alternatif" tipis
  bk_nadaalternatif: { cat: 'Kotak sumber', brand: 'd5dbd69e', name: 'Kotak aksen', label: 'nada alternatif', labelName: 'Nama akun', src: 'Source:',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#202020', c2: '#FFFFFF', c3: '#19E3CD', cn: ['Kotak', 'Teks', 'Aksen & ikon'], hi: '#19E3CD',
    sb: { fs: 56, lh: 68, top: 115, gap: 76, sf: 20, bot: 36, pad: 56, w: 700, acc: 11, mark: [{ k: 'poly', pts: [[77.8,13.3],[75.0,16.1],[73.3,19.4],[73.3,21.2],[71.7,24.4],[70.8,32.9],[68.3,38.8],[65.4,41.7],[63.6,41.7],[62.9,42.5],[58.6,42.5],[58.3,43.8],[65.4,44.9],[69.2,48.6],[70.0,52.1],[70.8,52.8],[72.5,64.6],[75.0,70.4],[77.8,73.2],[82.1,73.2],[84.9,70.4],[86.5,67.1],[89.9,49.4],[92.8,44.9],[94.4,44.0],[97.9,44.0],[100.8,46.9],[103.3,57.9],[105.3,59.9],[107.9,59.9],[109.9,57.9],[109.9,56.1],[110.7,55.4],[110.7,53.6],[113.2,47.8],[115.3,45.7],[119.6,44.0],[119.9,42.8],[114.0,39.6],[114.0,38.6],[111.5,35.4],[109.9,28.6],[107.1,25.8],[106.1,25.8],[103.3,28.6],[100.8,39.6],[97.9,42.5],[94.4,42.5],[92.8,41.7],[89.9,37.1],[89.0,30.3],[88.2,29.6],[88.2,26.1],[87.4,25.4],[87.4,21.9],[84.9,16.1],[82.1,13.3]], fill: 'c3' }],
      lab: { x: 123, y: 51, f: 28, w1: 700, w2: 400, col: 'c2' } } },
  // funclip.indo: pita biru selebar layar bergaris kuning (di bawah kotak, sampai bawah layar), kotak biru berbingkai kuning
  // menjorok di atasnya, tag nama akun kuning di tengah atas, judul Montserrat putih rata tengah. c3 bingkai, tag & garis
  bk_funclip: { cat: 'Kotak sumber', brand: '760790a8', name: 'Kotak pita', label: 'funclip.indo', labelName: 'Nama akun',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#2957CA', c2: '#FFFFFF', c3: '#F7D95E', cn: ['Kotak & pita', 'Teks', 'Bingkai & tag'], hi: '#F7D95E',
    sb: { ff: 'mont', fs: 62, lh: 77, top: 75.1, gap: 52, pad: 60, r: 20, w: 700, ta: 'center', bd: 6, ox: 52.2, ir: 52.2, nosrc: 1, below: 360,
      ctag: { up: 23.6, h: 54, f: 30, w: 800, px: 22, ty: 35.4, r: 6, font: '"ClipW Montserrat", "Clip Montserrat", sans-serif', tc: '#281503' },
      mark: [{ k: 'box', under: 1, x: -75, y: 190, w: 1050, h: 1400, r: 0, fill: 'c1' }, { k: 'box', under: 1, x: -75, y: 190, w: 1050, h: 5, r: 0, fill: 'c3' }] } },
  // Hidup Bercerita: label akun bertingkat (kata pertama di atas, sisanya di bawah) di kotak hitam menempel di atas kotak ungu,
  // lipatan segitiga hitam di pojok kiri atas kotak, ekor balon di kanan bawah. Baris sumber = isian src. c3 latar label & lipatan
  bk_hidupbercerita: { cat: 'Kotak sumber', brand: '5674a74a', name: 'Kotak cerita', label: 'HIDUP BERCERITA', labelName: 'Label akun', src: 'Source:',
    text: 'Tulis judul atau kalimat hook kamu di sini', c1: '#9600FF', c2: '#FFFFFF', c3: '#111111', cn: ['Kotak', 'Teks', 'Label'], hi: '#FFD43B',
    sb: { fs: 52, lh: 62, top: 64, gap: 44, sf: 20, bot: 46, pad: 22, tag: { f: 42, h: 51, px: 11 }, fold: [97, 48], tail: { x: 776, w: 62, h: 52 } } },
  minimal: { cat: 'Grafik news', name: 'Minimal', label: 'TERKINI', text: 'Pemerintah Umumkan Kebijakan Baru untuk Pekerja Muda',
    c1: '#2F7BF0', c2: '#0E131B', c3: '#FFFFFF', cn: ['Aksen', 'Kotak', 'Teks'] },
};
// Template tim dari Brand kit (window.BRAND_KIT disisipkan halaman sebelum file ini): tipe kit_<id>, lihat kitCanvas()
// Kategori = nama akun Brand kit (mis. "Sinema Update"); kitCat menandai kategori template tim
const KIT = (typeof window !== 'undefined' && window.BRAND_KIT) || { kits: [], kits_all: [], items: [] };
const kitName = id => (KIT.kits_all || KIT.kits || []).find(k => k.id === id)?.name || 'Brand kit';
for (const K of KIT.items || []) {
  if (K.kind !== 'headline') continue;
  const s1 = K.slots.find(s => s.src === 'text'), s2 = K.slots.find(s => s.src === 'label');
  GFX['kit_' + K.id] = { cat: kitName(K.kit), kitCat: true, name: K.name, kit: K, hidden: !!K.deleted || !(KIT.kits || []).some(k => k.id === K.kit),
    text: s1?.sample || 'Headline hook kamu di sini', label: s2?.sample || '', noLabel: !s2,
    textName: s1?.name || 'Headline', labelName: s2?.name || 'Label',
    c1: '#FFFFFF', c2: '#FFFFFF', c3: s1?.color || '#FFFFFF', ...(s2 ? { c4: s2.color, c5: s2.color } : {}), cn: [] };
}
// Template headline khas brand: template kode di GFX dengan brand: '<id Brand kit>' (tipe bk_*). Kategorinya = nama brand,
// tampil paling atas (kitCat); tersembunyi kalau Brand kit-nya dihapus / belum terpasang di laptop ini.
// Posisi & ukuran tiap template brand mengikuti preview layar yang dikirim brand-nya (pusat x, y & lebar, pecahan layar 1080×1920;
// diukur dari kotak di preview, y dihitung dari tepi atas kotak dengan teks bawaan). Template tanpa preview: bawah layar, lebar 84%.
const BK_PLACE = {
  bk_sudutgaya: { x: 0.5, y: 0.757, w: 0.976 },
  bk_ruanghealing: { x: 0.5, y: 0.759, w: 1.04 },
  bk_hidupbercerita: { x: 0.5, y: 0.734, w: 0.976 },
  bk_dailyvibez: { x: 0.5, y: 0.76, w: 0.976 },
  bk_dailypleasure: { x: 0.495, y: 0.768, w: 0.986 },
  bk_buzzdit: { x: 0.5, y: 0.777, w: 1.04 },
  bk_trendloop: { x: 0.5, y: 0.745, w: 1.04 },
  bk_nextupdaily: { x: 0.5, y: 0.75, w: 0.976 },
  bk_daybrief: { x: 0.5, y: 0.738, w: 0.976 },
  bk_beatverse: { x: 0.497, y: 0.719, w: 0.982 },
  bk_dailyspill: { x: 0.5, y: 0.777, w: 1.04 },
  bk_popgroove: { x: 0.5, y: 0.75, w: 1.04 },
  bk_audiosphere: { x: 0.5, y: 0.75, w: 1.04 },
  bk_reffroom: { x: 0.5, y: 0.731, w: 0.976 },
  bk_soundspill: { x: 0.5, y: 0.723, w: 0.976 },
  bk_temponesia: { x: 0.5, y: 0.7, w: 1.04 },
  bk_bedabeat: { x: 0.5, y: 0.708, w: 0.976 },
  bk_genretika: { x: 0.5, y: 0.731, w: 0.976 },
  bk_kabarmusik: { x: 0.5, y: 0.731, w: 0.976 },
  bk_nadaalternatif: { x: 0.5, y: 0.75, w: 1.04 },
  bk_funclip: { x: 0.5, y: 0.786, w: 1.04 }
};
for (const [key, t] of Object.entries(GFX)) {
  if (!t.brand) continue;
  t.cat = kitName(t.brand); t.kitCat = true;
  t.place ??= BK_PLACE[key] || { x: 0.5, y: 0.78, w: 0.84 };
  t.hidden = !(KIT.kits || []).some(k => k.id === t.brand);
}
const GFX_W = 900;  // lebar desain grafik (px pada layar 1080)
const gfxFont = (st, sz) => `${st} ${sz}px "Clip Montserrat", "Arial Black", sans-serif`;
function wrapText(g, text, maxW) {
  const words = String(text).split(/\s+/).filter(Boolean), lines = [];
  let cur = '';
  for (const w of words) {
    const t = cur ? cur + ' ' + w : w;
    if (cur && g.measureText(t).width > maxW) { lines.push(cur); cur = w; } else cur = t;
  }
  if (cur) lines.push(cur);
  return lines.length ? lines : [' '];
}
// Teks dengan sorotan: bagian yang diapit *bintang* berwarna sorotan. Satu kata bisa berisi beberapa bagian
// ("nafsu*," = "nafsu" sorotan + "," biasa) supaya tanda baca tetap menempel. Dibungkus per kata seperti wrapText.
function richLines(g, text, maxW) {
  const words = [];
  let hi = false;
  for (const raw of String(text).split(/\s+/).filter(Boolean)) {
    const runs = [];
    raw.split('*').forEach((t, i) => {
      if (i > 0) hi = !hi;
      if (t) runs.push({ t, hi });
    });
    if (runs.length) words.push({ w: runs.map(r => r.t).join(''), runs });
  }
  const lines = [];
  let cur = [], curT = '';
  for (const w of words) {
    const t = curT ? curT + ' ' + w.w : w.w;
    if (cur.length && g.measureText(t).width > maxW) { lines.push(cur); cur = [w]; curT = w.w; } else { cur.push(w); curT = t; }
  }
  if (cur.length) lines.push(cur);
  return lines.length ? lines : [[{ w: ' ', runs: [{ t: ' ', hi: false }] }]];
}
// Warna sorotan teks (*kata*): pilihan user (hc); bawaan = aksen kartu kutipan, atau kuning di teks terang / merah di teks gelap
const isLightHex = hex => { const n = parseInt(String(hex || '#000000').slice(1), 16); return (0.299 * (n >> 16) + 0.587 * (n >> 8 & 255) + 0.114 * (n & 255)) > 150; };
const gfxHi = p => p.hc || (String(p.type).startsWith('quote') ? p.c1 : isLightHex(p.c3) ? '#FFD43B' : '#E3262E');
// Sedikit lebih gelap / terang untuk gradasi kotak
function shade(hex, f) {
  const n = parseInt(hex.slice(1), 16), c = v => Math.max(0, Math.min(255, Math.round(v + (f < 0 ? v : 255 - v) * f)));
  return `rgb(${c(n >> 16)},${c(n >> 8 & 255)},${c(n & 255)})`;
}
// Gambar grafik ke canvas baru (skala = kerapatan piksel). Mengembalikan canvas.
// Font teks utama pilihan (p.tf = kunci font subtitle): [keluarga file bawaan, keluarga per ketebalan, daftar ketebalan asli].
// Butuh FONTS di halaman (editor); tanpa itu / kosong = font bawaan template (Montserrat)
function gfxTitleFont(p) {
  const f = p.tf && typeof FONTS !== 'undefined' ? FONTS.find(x => x.k === p.tf) : null;
  return f ? { fam: f.family, wf: f.wf, ws: f.w || [] } : null;
}
async function gfxCanvas(p, scale = 2) {
  if (GFX[p.type]?.kit) return kitCanvas(p, scale);
  await Promise.all(['800', 'italic 800', '900', '700'].map(w => document.fonts.load(`${w} 40px "Clip Montserrat"`).catch(() => {})));
  const TF = gfxTitleFont(p), tw = p.tw && (!TF || TF.ws.includes(+p.tw)) ? p.tw : '';
  if (tw) await document.fonts.load(`${tw} 40px "${TF ? TF.wf : 'ClipW Montserrat'}"`).catch(() => {});
  if (TF) await document.fonts.load(`40px "${TF.fam}"`).catch(() => {});
  if (GFX[p.type]?.sb) await Promise.all(['40px "Clip Bebas Neue"', '400 40px "ClipW Poppins"', '500 40px "ClipW Poppins"', '600 40px "ClipW Poppins"', '700 40px "ClipW Poppins"', '800 40px "ClipW Inter"', '600 40px "ClipW Montserrat"', '700 40px "ClipW Montserrat"', '800 40px "ClipW Montserrat"'].map(f => document.fonts.load(f).catch(() => {})));
  if (String(p.type).startsWith('quote')) await Promise.all(['Clip Anton', 'Clip Roboto Slab', 'Clip Playfair Display']
    .map(f => document.fonts.load(`700 40px "${f}"`).catch(() => {})));
  const meas = document.createElement('canvas').getContext('2d');
  const M = 18, ops = [];
  let W = GFX_W;   // teks polos: kanvas selebar teks
  let H = 0;
  const text = (font, upper) => { meas.font = font; return upper ? String(p.text || '').toUpperCase() : String(p.text || ''); };
  const label = String(p.label || '');
  const T = p.type, HI = gfxHi(p);
  // Teks utama di semua template: *kata* = warna sorotan (lihat richLines); lebar baris untuk ukuran kotak
  const lineW = ws => meas.measureText(ws.map(w => w.w).join(' ')).width;
  // Ukuran label (kotak + teks label), 60–200% dari ukuran bawaan template
  const k = Math.max(0.6, Math.min(2, (p.ls ?? 100) / 100));
  // Teks utama: ukuran (ts %), jarak baris (lh %), ketebalan (tw) & perataan (ta); kosong = bawaan template
  const ts = Math.max(0.6, Math.min(1.6, (p.ts ?? 100) / 100)), lhf = Math.max(0.7, Math.min(1.6, (p.lh ?? 100) / 100));
  // Ketebalan pilihan memakai file ketebalan asli (keluarga "ClipW …"); font pilihan tanpa ketebalan = file bawaan font itu
  // (tanpa tebal sintetis); keduanya kosong = font template
  const titleFont = (st, sz) => tw
    ? `${/italic/.test(st) ? 'italic ' : ''}${tw} ${sz * ts}px "${TF ? TF.wf : 'ClipW Montserrat'}", "${TF ? TF.fam : 'Clip Montserrat'}", sans-serif`
    : TF ? `${sz * ts}px "${TF.fam}", "Clip Montserrat", sans-serif` : gfxFont(st, sz * ts);
  const LH = base => base * ts * lhf;
  const place = (def, left, right) => {
    const align = p.ta || def;
    return { align, x: align === 'left' ? left : align === 'right' ? right : (left + right) / 2 };
  };
  if (GFX[T]?.plain) {
    // Teks polos: rata tengah (bisa diubah), garis tepi tebal sw atau kotak bulat di belakang teks; lebar kanvas = baris terpanjang
    const P = GFX[T].plain, hf = TF || tw ? titleFont(String(P.w), P.fs) : `${P.w} ${P.fs * ts}px "ClipW ${P.fam}", "Clip ${P.fam}", "Clip Montserrat", sans-serif`;
    await document.fonts.load(hf).catch(() => {});
    meas.font = hf;
    const fs = P.fs * ts, sw = P.box ? 0 : P.sw * 2, padX = P.box ? fs * 0.45 : sw / 2 + 6, padY = P.box ? fs * 0.3 : sw / 2 + 6;
    const lines = richLines(meas, String(p.text || ' '), GFX_W - padX * 2), lh = LH(P.fs * 1.22);
    const sp = meas.measureText(' ').width, lw = l => l.reduce((a, w) => a + meas.measureText(w.w).width, 0) + sp * Math.max(0, l.length - 1);
    W = Math.max(40, Math.ceil(Math.max(...lines.map(lw), fs * 0.5) + padX * 2));
    const bh = Math.ceil(lines.length * lh + padY * 2), pl = place('center', padX, W - padX);
    if (P.box) ops.push({ k: 'box', x: 0, y: 0, w: W, h: bh, r: Math.round(fs * 0.22), fill: p.c2 });
    lines.forEach((l, i) => ops.push({ k: 'rich', x: pl.x, align: pl.align, y: padY + i * lh + (lh - fs) / 2 + fs * 0.8, words: l, font: hf, fill: p.c1,
      hi: p.hc || GFX[T].hi, stroke: sw ? p.c2 : null, lw: sw }));
    H = bh;
  } else if (T === 'clipnews') {
    const bf = gfxFont('italic 800', 42 * k); meas.font = bf;
    const bw = Math.min(W - 22, meas.measureText(label).width + 56 * k), bh = 74 * k;
    const hf = titleFont('italic 800', 46), lines = richLines(meas, text(hf, true), W - 88), lh = LH(60), pl = place('left', 44, W - 44);
    const by = bh * 0.62, bhh = 40 + bh * 0.38 + lines.length * lh + 34;
    ops.push({ k: 'box', x: 0, y: by, w: W, h: bhh, r: 16, fill: p.c2, grad: true, shadow: true });
    lines.forEach((l, i) => ops.push({ k: 'rich', x: pl.x, align: pl.align, y: by + 40 + bh * 0.38 + i * lh + lh * 0.78, words: l, font: hf, fill: p.c3, hi: HI }));
    if (label) {
      ops.push({ k: 'box', x: 22, y: 0, w: bw, h: bh, r: 12, fill: p.c1, shadow: true });
      ops.push({ k: 'text', x: 22 + bw / 2, y: bh * 0.7, t: label, font: bf, fill: '#FFFFFF', align: 'center' });
    }
    H = by + bhh;
  } else if (T === 'news') {
    const tf = gfxFont('900', 32 * k); meas.font = tf;
    const tw = Math.min(W, meas.measureText(label.toUpperCase()).width + 36 * k), th = label ? 52 * k : 0;
    const hf = titleFont('800', 48), lines = richLines(meas, text(hf, true), W - 64), lh = LH(60), pl = place('left', 32, W - 32);
    const bh = lines.length * lh + 52;
    ops.push({ k: 'box', x: 0, y: th, w: W, h: bh, r: 0, fill: p.c2, shadow: true });
    lines.forEach((l, i) => ops.push({ k: 'rich', x: pl.x, align: pl.align, y: th + 26 + i * lh + lh * 0.8, words: l, font: hf, fill: p.c3, hi: HI }));
    if (label) {
      ops.push({ k: 'box', x: 0, y: 0, w: tw, h: th, r: 0, fill: p.c1 });
      ops.push({ k: 'text', x: 18 * k, y: th * 0.72, t: label.toUpperCase(), font: tf, fill: '#FFFFFF' });
    }
    H = th + bh;
  } else if (T === 'viral') {
    const bf = gfxFont('900', 52 * k); meas.font = bf;
    const bw = Math.min(W, meas.measureText(label).width + 64 * k), bh = label ? 92 * k : 0;
    const hf = titleFont('800', 54), lines = richLines(meas, text(hf, false), W - 72), lh = LH(66), pl = place('center', 36, W - 36);
    const by = Math.max(0, bh - 16 * k), bhh = lines.length * lh + 56 + (label ? 16 : 0);
    ops.push({ k: 'box', x: 0, y: by, w: W, h: bhh, r: 8, fill: p.c2, shadow: true });
    lines.forEach((l, i) => ops.push({ k: 'rich', x: pl.x, y: by + 28 + (label ? 16 : 0) + i * lh + lh * 0.78, words: l, font: hf, fill: p.c3, hi: HI, align: pl.align }));
    if (label) {
      ops.push({ k: 'box', x: (W - bw) / 2, y: 0, w: bw, h: bh, r: 8, fill: p.c1, shadow: true });
      ops.push({ k: 'text', x: W / 2, y: bh * 0.68, t: label, font: bf, fill: '#FFFFFF', align: 'center' });
    }
    H = by + bhh;
  } else if (T.startsWith('banner')) {
    // Banner judul selebar layar: pita dari tepi kiri ke kanan (bergaris di atas), kartu bergaris berisi judul rata tengah,
    // label kecil menimpa garis atas kartu. Variasi bentuk: sudut kartu, posisi & bentuk label
    const SH = { banner_square: { r: 4, tab: 'left', tr: 2 }, banner_pill: { r: 52, tab: 'center', tr: 'pill' } }[T] || { r: 26, tab: 'center', tr: 8 };
    const lf = gfxFont('700', 30 * k), hf = titleFont('700', 62); meas.font = lf;
    const tabW = Math.min(W - 120, meas.measureText(label).width + (SH.tr === 'pill' ? 56 : 40) * k), tabH = label ? 54 * k : 0;
    meas.font = hf;
    const cx = 40, cw = W - 80, lines = richLines(meas, String(p.text || ''), cw - 90), lh = LH(76), pl = place('center', cx + 45, cx + cw - 45);
    const cy = tabH / 2, ch = (label ? 34 + tabH / 2 : 40) + lines.length * lh + 34;
    // Pita sampai bawah layar: diperpanjang sebesar ext (dihitung fitBand dari posisi grafik)
    const bandY = cy + ch * 0.58, bottom = cy + ch + 46 + (p.fill !== false ? Math.max(0, p.ext || 0) : 0);
    ops.push({ k: 'box', x: -M, y: bandY, w: W + M * 2, h: bottom - bandY + M, r: 0, fill: p.c1 });
    ops.push({ k: 'box', x: -M, y: bandY, w: W + M * 2, h: 7, r: 0, fill: p.c2 });
    ops.push({ k: 'box', x: cx, y: cy, w: cw, h: ch, r: SH.r, fill: p.c1, line: p.c2, lw: 9, shadow: true });
    lines.forEach((l, i) => ops.push({ k: 'rich', x: pl.x, y: cy + (label ? 34 + tabH / 2 : 40) + i * lh + lh * 0.8, words: l, font: hf, fill: p.c3, hi: HI, align: pl.align }));
    if (label) {
      const tx = SH.tab === 'left' ? cx + 34 : (W - tabW) / 2;
      ops.push({ k: 'box', x: tx, y: 0, w: tabW, h: tabH, r: SH.tr === 'pill' ? tabH / 2 : SH.tr * k, fill: p.c4 || p.c1, line: p.c2, lw: 4 * k });
      ops.push({ k: 'text', x: tx + tabW / 2, y: tabH * 0.7, t: label, font: lf, fill: p.c5 || p.c3, align: 'center' });
    }
    H = bottom;
  } else if (T.startsWith('hook')) {
    // Teks hook: kotak membulat selebar teks (polos / gradasi), atau tanpa kotak dengan garis tepi tebal; teks tebal rata tengah
    const outline = T === 'hook_outline', hf = titleFont(outline ? '900' : '800', outline ? 56 : 50); meas.font = hf;
    const lines = richLines(meas, String(p.text || ''), W - 120), lh = LH(outline ? 68 : 62);
    const bw = Math.min(W, Math.max(...lines.map(lineW)) + 96), bh = lines.length * lh + 52;
    if (!outline) ops.push({ k: 'box', x: (W - bw) / 2, y: 0, w: bw, h: bh, r: 14, fill: p.c2, shadow: true, grad2: T === 'hook_grad' ? p.c1 : null });
    const pl = place('center', (W - bw) / 2 + 48, (W + bw) / 2 - 48);
    lines.forEach((l, i) => ops.push({ k: 'rich', x: pl.x, y: 26 + i * lh + lh * 0.78, words: l, font: hf, fill: p.c3, hi: HI, align: pl.align, stroke: outline ? p.c2 : null }));
    H = bh;
  } else if (T.startsWith('quote')) {
    // Kartu kutipan. Teks utama huruf kapital (font Anton), *kata* = warna sorotan; label = baris sumber di bawah garis
    const qf = tw || TF ? titleFont('', 56) : `${56 * ts}px "Clip Anton", "Arial Narrow", sans-serif`;
    const ff = `600 ${28 * k}px "Clip Roboto Slab", Georgia, serif`;
    meas.font = qf;
    const SX = 24, SY = 22;                       // geser bayangan blok: ke kiri-bawah
    const br = 50 * Math.min(1.3, k);             // jari-jari lencana tanda kutip
    const cx = SX + 6, cw = W - cx - 8, padX = 54, cy = br - 4;
    const lines = richLines(meas, String(p.text || '').toUpperCase(), cw - padX * 2), lh = LH(68);
    const pl = place('left', cx + padX, cx + cw - padX);
    const top = cy + 58, textH = lines.length * lh;
    const foot = label ? 30 + 44 * k : 0;
    const ch = top - cy + textH + (label ? 26 : 0) + foot + 40;
    ops.push({ k: 'box', x: cx - SX, y: cy + SY, w: cw, h: ch, r: 30, fill: p.c1 });
    ops.push({ k: 'box', x: cx, y: cy, w: cw, h: ch, r: 30, fill: p.c2, line: '#111111', lw: 9 });
    lines.forEach((ws, i) => ops.push({ k: 'rich', x: pl.x, align: pl.align, y: top + i * lh + lh * 0.82, words: ws, font: qf, fill: p.c3, hi: HI }));
    if (label) {
      const ly = top + textH + 22;
      ops.push({ k: 'line', x1: cx + padX, y1: ly, x2: cx + cw - padX, y2: ly, stroke: p.c1, lw: 5, dash: [2, 12] });
      ops.push({ k: 'text', x: cx + padX, y: ly + 22 + 32 * k, t: label, font: ff, fill: p.c3, alpha: 0.85 });
    }
    // Lencana tanda kutip di pojok kanan atas kartu
    const bx = cx + cw - 34, by = cy + 4;
    ops.push({ k: 'circle', x: bx, y: by, r: br + 9, fill: '#FFFFFF', line: '#111111', lw: 5 });
    ops.push({ k: 'circle', x: bx, y: by, r: br, fill: p.c1 });
    ops.push({ k: 'text', x: bx, y: by + br * 0.95, t: '“', font: `900 ${br * 2.3}px "Clip Playfair Display", Georgia, serif`, fill: '#FFFFFF', align: 'center' });
    H = cy + ch + SY;
  } else if (T.startsWith('tab_')) {
    // Kartu tab: label dua baris (kata pertama di tab putih berwarna kotak, sisanya putih menimpa garis atas kartu),
    // lipatan miring di kiri tab, teks utama di dalam kartu
    const lf = gfxFont('900', 44 * k), [w1, ...rest] = label.trim().split(/\s+/), w2 = rest.join(' ');
    meas.font = lf;
    const tx = 64, tabH = label ? 52 * k : 0, tabW = label ? meas.measureText(w1).width + 18 * k : 0;
    const by = tabH, LW = 18 * Math.max(0, Math.min(2.5, (p.bw ?? 100) / 100)), hf = titleFont('800', 52); meas.font = hf;
    const pad = 56, lines = richLines(meas, String(p.text || ''), W - pad * 2), lh = LH(64), pl = place('left', pad, W - pad);
    const top = by + (w2 ? LW / 2 + 46 * k + 30 : 50);
    const bh = Math.max(220, top - by + lines.length * lh + 46);
    const ins = Math.max(0, (LW - 18) / 2);  // garis lebih tebal dari bawaan: kartu menyempit agar garis tidak terpotong tepi
    ops.push({ k: 'box', x: ins, y: by, w: W - ins * 2, h: bh, r: 48, fill: p.c1, line: LW > 0 ? p.c2 : null, lw: LW, shadow: true });
    if (label) {
      const f = 24 * k;  // lipatan miring berwarna kotak di kiri tab, menutup garis atas kartu
      ops.push({ k: 'poly', pts: [[tx - f, by + LW / 2], [tx - f, f * 0.8], [tx - f * 0.2, 0], [tx + 1, 0], [tx + 1, by + LW / 2]], fill: p.c1 });
      ops.push({ k: 'box', x: tx, y: 0, w: tabW, h: tabH, r: 0, fill: p.c2 });
      ops.push({ k: 'text', x: tx + 8 * k, y: tabH * 0.8, t: w1, font: lf, fill: p.c1 });
      if (w2) ops.push({ k: 'text', x: tx + 26 * k, y: by + LW / 2 + 38 * k, t: w2, font: lf, fill: p.c2 });
    }
    lines.forEach((l, i) => ops.push({ k: 'rich', x: pl.x, align: pl.align, y: top + i * lh + lh * 0.78, words: l, font: hf, fill: p.c3, hi: HI }));
    H = by + bh + ins;
  } else if (GFX[T]?.sb) {
    // Kotak sumber: judul rata kiri (bawaan Poppins 600), baris sumber Poppins 600 kecil di bawah judul
    // Bintang (S.star) menyembul di kiri atas kotak: kotak bergeser ox ke kanan & oy ke bawah (semua ops cabang ini digeser di akhir)
    const S = GFX[T].sb, ox = S.star ? S.star.ox : S.ox || 0, acc = S.acc && p.c3 ? S.acc : 0, BW = W - acc - ox - (S.ir || 0), op0 = ops.length;
    // S.ir: kotak menjorok dari tepi kanan desain (dengan ox = jorok kiri), mis. kotak di atas pita selebar layar
    // Label akun bertingkat (S.tag) di atas kotak: kotak mulai di oy. Template dengan isian src: label = nama akun,
    // baris sumber = src; tanpa isian src, label = baris sumber
    const src = S.nosrc ? '' : GFX[T].src !== undefined ? String(p.src ?? GFX[T].src) : label;   // nosrc: tanpa baris sumber (label = tag nama akun)
    let oy = S.star ? S.star.oy : S.oy ? S.oy : S.ptag && label.trim() ? S.ptag.up : S.ctag && label.trim() ? S.ctag.up * k : 0;
    if (S.tag && label.trim()) {
      const tf = `800 ${S.tag.f * k}px "ClipW Inter", "Clip Inter", "Clip Montserrat", sans-serif`, rh = S.tag.h * k, px = S.tag.px * k;
      const [w1, ...rest] = label.trim().split(/\s+/), rows = rest.length ? [w1, rest.join(' ')] : [w1];
      meas.font = tf; oy = rows.length * rh;
      rows.forEach((t, i) => {
        ops.push({ k: 'box', x: 0, y: i * rh, w: Math.min(W, meas.measureText(t).width + px * 2), h: rh + 1, r: 0, fill: p.c3 });
        ops.push({ k: 'text', x: px, y: i * rh + rh * 0.79, t, font: tf, fill: p.c2 });
      });
    }
    const hf = TF || tw ? titleFont('700', S.fs) : S.ff === 'mont' ? `${S.w || 700} ${S.fs * ts}px "ClipW Montserrat", "Clip Montserrat", sans-serif`
      : `${S.w || 600} ${S.fs * ts}px "ClipW Poppins", "Clip Poppins", "Clip Montserrat", sans-serif`;
    meas.font = hf;
    const pad = S.pad, pr = S.pr ?? pad, lines = richLines(meas, String(p.text || ''), BW - pad - pr), lh = LH(S.lh), pl = place(S.ta || 'left', pad, BW - pr);
    const b0 = S.top + S.fs * ts * 0.74, last = b0 + (lines.length - 1) * lh;
    const sf = `${S.sw || 600} ${S.sf * k}px "ClipW Poppins", "Clip Poppins", "Clip Montserrat", sans-serif`, sy = last + S.gap + S.sf * k;
    const bh = src ? sy + S.bot : last + S.gap;
    const ib = ops.length;
    // Aksen siku (kanan + bawah) sebagai dua jalur, bukan satu kotak di belakang: tidak ada sisa warna aksen di tepi kiri/atas
    if (acc) ops.push({ k: 'box', x: BW - 1, y: oy, w: W - BW + 1, h: bh + acc, r: 0, fill: p.c3 }, { k: 'box', x: 0, y: oy + bh - 1, w: W, h: acc + 1, r: 0, fill: p.c3 });
    // S.bd: bingkai setebal bd warna c3 (kotak c3 + kotak c1 menjorok bd)
    const bd = S.bd || 0;
    if (bd) ops.push({ k: 'box', x: 0, y: oy, w: BW, h: bh, r: S.r || 0, fill: p.c3 });
    ops.push({ k: 'box', x: bd, y: oy + bd, w: BW - bd * 2, h: bh - bd * 2, r: bd ? Math.max(0, (S.r || 0) - bd) : S.r || 0, fill: p.c1, stops: S.stops && p.c1 === GFX[T].c1 ? S.stops : null,
      hstops: S.hstops && p.c1 === GFX[T].c1 ? S.hstops : null });
    // Tanda brand dari bentuk dasar (S.mark: circle / box / poly, relatif pojok kiri atas kotak), di bawah teks; fill = kunci warna ('c1'…) atau hex
    const colOf = v => /^c\d$/.test(v) ? p[v] : v;
    // b: y relatif tepi bawah kotak · under: digambar di bawah kotak · holes: lubang (evenodd)
    const under = [];
    for (const m of S.mark || []) {
      const y0 = oy + (m.b ? bh : 0), sh = r => r.map(([x, y]) => [x, y0 + y]);
      (m.under ? under : ops).push({ ...m, fill: colOf(m.fill), y: m.y != null ? y0 + m.y : undefined, pts: m.pts && sh(m.pts), holes: m.holes && m.holes.map(sh) });
    }
    ops.splice(ib, 0, ...under);
    if (S.fold && oy) ops.push({ k: 'poly', pts: [[0, oy - 1], [S.fold[0], oy - 1], [0, oy + S.fold[1]]], fill: p.c3 });
    if (S.tail) ops.push({ k: 'poly', pts: [[S.tail.x - S.tail.w / 2, oy + bh - 1], [S.tail.x + S.tail.w / 2, oy + bh - 1], [S.tail.x, oy + bh + S.tail.h]], fill: p.c1 });
    lines.forEach((l, i) => ops.push({ k: 'rich', x: pl.x, align: pl.align, y: oy + b0 + i * lh, words: l, font: hf, fill: p.c2, hi: p.hc || GFX[T].hi }));
    if (src) ops.push({ k: 'text', x: pad, y: oy + sy, t: src, font: sf, fill: p.c2 });
    if (S.star) {
      // Bintang baling-baling 6 bilah (titik relatif pojok kiri atas kotak, dari desain), lalu nama akun:
      // kata pertama tipis, sisanya tebal, di tepi atas kotak
      ops.push({ k: 'poly', pts: S.star.pts.map(([x, y]) => [x, oy + y]), fill: p.c3 });
    }
    if (S.lab && label.trim()) {
      // Nama akun di tepi atas kotak: kata pertama ketebalan w1, sisanya w2 — sebaris, atau di baris berikut (nl = jarak baris)
      const L = S.lab, fam = '"ClipW Poppins", "Clip Poppins", sans-serif', fill = colOf(L.col || 'c2');
      const [w1, ...rest] = label.trim().split(/\s+/), f1 = `${L.w1 ?? 400} ${L.f * k}px ${fam}`, f2 = `${L.w2 ?? 700} ${L.f * k}px ${fam}`;
      meas.font = f1;
      if (L.align === 'center') ops.push({ k: 'text', x: L.x, y: oy + L.y, t: label.trim(), font: f1, fill, align: 'center' });   // rata tengah: satu ketebalan
      else {
        const x2 = L.nl ? L.x : L.x + meas.measureText(w1 + ' ').width, y2 = oy + L.y + (L.nl ? L.nl * k : 0);
        ops.push({ k: 'text', x: L.x, y: oy + L.y, t: w1, font: f1, fill });
        if (rest.length) ops.push({ k: 'text', x: x2, y: y2, t: rest.join(' '), font: f2, fill });
      }
      if (S.sub) ops.push({ k: 'text', x: S.sub.x, y: oy + S.sub.y, t: S.sub.t, font: `${S.sub.w} ${S.sub.f * k}px ${fam}`, fill, align: S.sub.align });
    }
    if (S.ptag && label.trim()) {
      // Tag jajaran genjang (sisi kiri & kanan miring sl) berisi nama akun, menumpuk di tepi atas kotak
      const T2 = S.ptag, tf = `500 ${T2.f * k}px "ClipW Poppins", "Clip Poppins", sans-serif`; meas.font = tf;
      const tw2 = T2.pl * k + meas.measureText(label.trim()).width + T2.pr * k, th = T2.h * k, x0 = T2.x, y0 = oy - T2.up * k;
      ops.push({ k: 'poly', pts: [[x0 + T2.sl, y0], [x0 + T2.sl + tw2, y0], [x0 + tw2, y0 + th], [x0, y0 + th]], fill: p.c3,
        grad2: p.c3 === GFX[T].c3 ? T2.g2 : null });
      ops.push({ k: 'text', x: x0 + T2.sl / 2 + T2.pl * k, y: y0 + T2.ty * k, t: label.trim(), font: tf, fill: p.c2 });
    }
    if (S.ctag && label.trim()) {
      // Tag nama akun di tengah atas kotak (bagian atasnya menyembul up), teks huruf ramping warna tc
      const C = S.ctag, tf = `${C.w ? C.w + ' ' : ''}${C.f * k}px ${C.font}`; meas.font = tf;
      const tw2 = meas.measureText(label.trim()).width + C.px * 2 * k;
      ops.push({ k: 'box', x: (BW - tw2) / 2, y: 0, w: tw2, h: C.h * k, r: C.r, fill: p.c3 });
      ops.push({ k: 'text', x: BW / 2, y: C.ty * k, t: label.trim(), font: tf, fill: C.tc, align: 'center' });
    }
    if (ox) for (const o of ops.slice(op0)) {
      if (o.pts) { o.pts = o.pts.map(([x, y]) => [x + ox, y]); if (o.holes) o.holes = o.holes.map(r => r.map(([x, y]) => [x + ox, y])); } else o.x += ox;
    }
    H = oy + bh + Math.max(acc, S.tail ? S.tail.h : 0, S.below || 0);
  } else if (T === 'breaking') {
    const tf = gfxFont('900', 30 * k); meas.font = tf;
    const tw = Math.min(W, meas.measureText(label.toUpperCase()).width + 40 * k), th = label ? 50 * k : 0;
    const hf = titleFont('800', 50), lines = richLines(meas, text(hf, false), W - 64), lh = LH(62), pl = place('left', 32, W - 32);
    const bh = lines.length * lh + 56;
    ops.push({ k: 'box', x: 0, y: th, w: W, h: bh, r: 10, fill: p.c2, grad: true, shadow: true });
    lines.forEach((l, i) => ops.push({ k: 'rich', x: pl.x, align: pl.align, y: th + 28 + i * lh + lh * 0.8, words: l, font: hf, fill: p.c3, hi: HI }));
    if (label) {
      ops.push({ k: 'box', x: 0, y: 0, w: tw, h: th + 10, r: 10, fill: p.c1 });
      ops.push({ k: 'text', x: 20 * k, y: th * 0.72, t: label.toUpperCase(), font: tf, fill: p.c2 });
    }
    H = th + bh;
  } else {
    const lf = gfxFont('800', 28 * k), hf = titleFont('700', 46); meas.font = hf;
    const lines = richLines(meas, String(p.text || ''), W - 100), lh = LH(58), top = label ? 36 + 38 * k : 36, pl = place('left', 50, W - 40);
    const bh = top + lines.length * lh + 34;
    ops.push({ k: 'box', x: 0, y: 0, w: W, h: bh, r: 18, fill: p.c2, alpha: .9, shadow: true });
    ops.push({ k: 'box', x: 0, y: 0, w: 10, h: bh, r: [18, 0, 0, 18], fill: p.c1 });
    if (label) ops.push({ k: 'text', x: 50, y: 30 + 28 * k, t: label.toUpperCase(), font: lf, fill: p.c1, spacing: 3 * k });
    lines.forEach((l, i) => ops.push({ k: 'rich', x: pl.x, align: pl.align, y: top + i * lh + lh * 0.78, words: l, font: hf, fill: p.c3, hi: HI }));
    H = bh;
  }
  const cv2 = document.createElement('canvas');
  cv2.width = Math.ceil((W + M * 2) * scale); cv2.height = Math.ceil((H + M * 2) * scale);
  const g = cv2.getContext('2d');
  g.scale(scale, scale);
  g.translate(M, M);
  for (const o of ops) {
    g.save();
    if (o.k === 'box') {
      if (o.shadow) { g.shadowColor = 'rgba(0,0,0,.35)'; g.shadowBlur = 16; g.shadowOffsetY = 5; }
      g.globalAlpha = o.alpha ?? 1;
      if (o.hstops) { const gr = g.createLinearGradient(o.x, 0, o.x + o.w, 0); o.hstops.forEach((c, i) => gr.addColorStop(i / (o.hstops.length - 1), c)); g.fillStyle = gr; }
      else if (o.stops) { const gr = g.createLinearGradient(0, o.y, 0, o.y + o.h); o.stops.forEach((c, i) => gr.addColorStop(i / (o.stops.length - 1), c)); g.fillStyle = gr; }
      else if (o.grad2) { const gr = g.createLinearGradient(o.x, o.y, o.x + o.w, o.y + o.h); gr.addColorStop(0, o.fill); gr.addColorStop(1, o.grad2); g.fillStyle = gr; }
      else if (o.grad) { const gr = g.createLinearGradient(0, o.y, 0, o.y + o.h); gr.addColorStop(0, shade(o.fill, .06)); gr.addColorStop(1, shade(o.fill, -.12)); g.fillStyle = gr; }
      else g.fillStyle = o.fill;
      g.beginPath(); g.roundRect(o.x, o.y, o.w, o.h, o.r); g.fill();
      if (o.line) { g.shadowColor = 'transparent'; g.lineWidth = o.lw || 4; g.strokeStyle = o.line; g.stroke(); }
    } else if (o.k === 'poly') {
      g.beginPath(); for (const r of [o.pts, ...(o.holes || [])]) { r.forEach(([x, y], i) => i ? g.lineTo(x, y) : g.moveTo(x, y)); g.closePath(); }
      if (o.grad2) {   // gradasi mendatar dari fill ke grad2 selebar titik-titiknya
        const xs = o.pts.map(q => q[0]), gr = g.createLinearGradient(Math.min(...xs), 0, Math.max(...xs), 0);
        gr.addColorStop(0, o.fill); gr.addColorStop(1, o.grad2); g.fillStyle = gr;
      } else g.fillStyle = o.fill;
      g.fill(o.holes ? 'evenodd' : 'nonzero');
    } else if (o.k === 'circle') {
      g.beginPath(); g.arc(o.x, o.y, o.r, 0, Math.PI * 2);
      g.fillStyle = o.fill; g.fill();
      if (o.line) { g.lineWidth = o.lw || 4; g.strokeStyle = o.line; g.stroke(); }
    } else if (o.k === 'line') {
      g.beginPath(); g.moveTo(o.x1, o.y1); g.lineTo(o.x2, o.y2);
      g.lineWidth = o.lw || 3; g.strokeStyle = o.stroke; g.lineCap = 'round';
      if (o.dash) g.setLineDash(o.dash);
      g.stroke();
    } else if (o.k === 'rich') {
      // Satu baris berisi kata biasa & kata sorotan, digambar berurutan sesuai perataan
      g.font = o.font; g.textAlign = 'left';
      const sp = g.measureText(' ').width, widths = o.words.map(w => g.measureText(w.w).width);
      const total = widths.reduce((a, b) => a + b, 0) + sp * Math.max(0, o.words.length - 1);
      const x0 = o.align === 'center' ? o.x - total / 2 : o.align === 'right' ? o.x - total : o.x;
      // Garis tepi (hook outline) digambar dulu untuk seluruh baris, baru isi huruf, supaya garis tidak menimpa huruf sebelahnya
      for (const pass of o.stroke ? ['stroke', 'fill'] : ['fill']) {
        let x = x0;
        o.words.forEach((w, i) => {
          let rx = x;
          for (const r of w.runs) {
            if (pass === 'stroke') { g.lineJoin = 'round'; g.lineWidth = o.lw || 12; g.strokeStyle = o.stroke; g.strokeText(r.t, rx, o.y); }
            else { g.fillStyle = r.hi ? o.hi : o.fill; g.fillText(r.t, rx, o.y); }
            rx += g.measureText(r.t).width;
          }
          x += widths[i] + sp;
        });
      }
    } else {
      g.font = o.font; g.fillStyle = o.fill; g.textAlign = o.align || 'left';
      if (o.alpha != null) g.globalAlpha = o.alpha;
      if (o.spacing) g.letterSpacing = o.spacing + 'px';
      if (o.stroke) { g.lineJoin = 'round'; g.lineWidth = 12; g.strokeStyle = o.stroke; g.strokeText(o.t, o.x, o.y); }
      g.fillText(o.t, o.x, o.y);
    }
    g.restore();
  }
  return cv2;
}

/* ---------- Template tim (Brand kit): gambar desain + kotak teks, teks mengecil otomatis supaya muat di kotaknya ---------- */
const kitImgs = new Map();
function kitImage(file) {
  if (!kitImgs.has(file)) kitImgs.set(file, new Promise((res, rej) => {
    const im = new Image();
    im.onload = () => res(im);
    im.onerror = () => { kitImgs.delete(file); rej(new Error('Gambar template tidak ditemukan.')); };
    im.src = 'previews/overlays/' + file;
  }));
  return kitImgs.get(file);
}
// Font kotak teks: '' = Montserrat, atau kunci font subtitle (butuh FONTS di halaman)
async function kitFont(key, weight) {
  const F = key && typeof FONTS !== 'undefined' ? FONTS.find(x => x.k === key) : null;
  const ws = F ? F.w || [] : [400, 500, 600, 700, 800, 900];
  const w = weight && ws.includes(+weight) ? weight : '';
  const wf = F ? F.wf : 'ClipW Montserrat', fam = F ? F.family : 'Clip Montserrat';
  if (w) await document.fonts.load(`${w} 40px "${wf}"`).catch(() => {});
  else await document.fonts.load(F ? `40px "${fam}"` : `800 40px "${fam}"`).catch(() => {});
  return w ? sz => `${w} ${sz}px "${wf}", "${fam}", sans-serif` : F ? sz => `${sz}px "${fam}", sans-serif` : sz => `800 ${sz}px "${fam}", sans-serif`;
}
// Satu kotak teks di koordinat gambar desain. o: { text, font(sz), size, lh, color, hi, align, valign, shadow }
function kitDrawSlot(g, box, o) {
  let size = o.size, lines;
  const fits = () => {
    g.font = o.font(size);
    lines = richLines(g, o.text, box.w);
    const wide = Math.max(...lines.map(l => g.measureText(l.map(w => w.w).join(' ')).width));
    return wide <= box.w + 0.5 && size * (1 + o.lh * (lines.length - 1)) <= box.h + 0.5;
  };
  while (!fits() && size > o.size * 0.25) size = Math.max(o.size * 0.25, size * 0.94);
  const L = size * o.lh, blockH = size + L * (lines.length - 1);
  const top = o.valign === 'top' ? box.y : o.valign === 'bottom' ? box.y + box.h - blockH : box.y + (box.h - blockH) / 2;
  const ax = o.align === 'center' ? box.x + box.w / 2 : o.align === 'right' ? box.x + box.w : box.x;
  g.save();
  g.font = o.font(size); g.textAlign = 'left'; g.textBaseline = 'alphabetic';
  if (o.shadow) { g.shadowColor = 'rgba(0,0,0,.5)'; g.shadowBlur = size * 0.18; g.shadowOffsetY = size * 0.05; }
  const sp = g.measureText(' ').width;
  lines.forEach((l, i) => {
    const widths = l.map(w => g.measureText(w.w).width), total = widths.reduce((a, b) => a + b, 0) + sp * (l.length - 1);
    let x = o.align === 'center' ? ax - total / 2 : o.align === 'right' ? ax - total : ax;
    const y = top + i * L + size * 0.8;
    l.forEach((w, j) => {
      let rx = x;
      for (const r of w.runs) { g.fillStyle = r.hi ? o.hi : o.color; g.fillText(r.t, rx, y); rx += g.measureText(r.t).width; }
      x += widths[j] + sp;
    });
  });
  g.restore();
}
// Kotak-kotak teks template. box(s) = kotak dalam koordinat kanvas (sebelum padding), pad dalam satuan yang sama.
// only: 'under' = hanya kotak di belakang design, 'over' = hanya yang di depan, null = semua
async function kitSlots(g, K, p, box, only) {
  for (const s of K.slots || []) {
    if (only && (only === 'under') !== !!s.under) continue;
    const main = s.src === 'text';
    let text = String((s.src === 'static' ? s.sample : main ? p.text : p.label) ?? '').trim();
    if (!text) continue;
    if (s.upper) text = text.toUpperCase();
    const font = await kitFont(main && p.tf ? p.tf : s.font, main && p.tw ? p.tw : s.weight);
    const k = Math.max(0.4, Math.min(2, ((main ? p.ts : s.src === "label" ? p.ls : 100) ?? 100) / 100));
    // Padding kiri-kanan: teks dibungkus & diratakan di dalam kotak dikurangi jarak tepi (maks. 45% lebar per sisi)
    const b = box(s), pad = Math.min(s.pad || 0, b.w * 0.45);
    kitDrawSlot(g, { x: b.x + pad, y: b.y, w: b.w - pad * 2, h: b.h }, {
      text, font, size: s.size * k, lh: s.lh * (main ? Math.max(0.7, Math.min(1.6, (p.lh ?? 100) / 100)) : 1),
      color: (main ? p.c3 : s.src === "label" ? p.c5 : null) || s.color, hi: p.hc || s.hc || '#FFD43B',
      align: (main && p.ta) || s.align, valign: s.valign, shadow: s.shadow,
    });
  }
}
// Gambar design dengan area bagian yang dipisah sudah dikosongkan (di-cache per gambar + daftar bagian)
let kitCutCache = null;
function kitCut(im, K, iw, ih) {
  if (!K.parts?.length) return im;
  const sig = K.file + JSON.stringify(K.parts.map(P => [P.sx, P.sy, P.sw, P.sh, !!P.fill]));
  if (kitCutCache?.sig === sig) return kitCutCache.c;
  const c = document.createElement('canvas');
  c.width = iw; c.height = ih;
  const g = c.getContext('2d', { willReadFrequently: true });
  g.drawImage(im, 0, 0, iw, ih);
  const img = g.getImageData(0, 0, iw, ih), d = img.data;
  for (const P of K.parts) {
    const x0 = Math.max(0, Math.round(P.sx * iw)), x1 = Math.min(iw, Math.round((P.sx + P.sw) * iw));
    const y0 = Math.max(0, Math.round(P.sy * ih)), y1 = Math.min(ih, Math.round((P.sy + P.sh) * ih));
    for (let y = y0; y < y1; y++) {
      // Isi: tiap baris = gradasi dari piksel tepat di kiri ke tepat di kanan area (cocok untuk latar gradasi / garis mendatar)
      const L = x0 > 0 ? (y * iw + x0 - 1) * 4 : -1, R = x1 < iw ? (y * iw + x1) * 4 : -1;
      for (let x = x0; x < x1; x++) {
        const i = (y * iw + x) * 4;
        if (!P.fill || (L < 0 && R < 0)) { d[i + 3] = 0; continue; }
        const t = L < 0 ? 1 : R < 0 ? 0 : (x - x0 + 1) / (x1 - x0 + 1);
        for (let k = 0; k < 4; k++) d[i + k] = Math.round((L < 0 ? d[R + k] : d[L + k]) * (1 - t) + (R < 0 ? d[L + k] : d[R + k]) * t);
      }
    }
  }
  g.putImageData(img, 0, 0);
  kitCutCache = { sig, c };
  return c;
}
/* ---------- Regangan pintar gambar design ----------
 * Kolom (atau baris) yang hampir sama persis dengan tetangganya = latar polos / gradasi / garis mendatar: boleh
 * diregangkan / dirapatkan. Kolom & baris lain (logo, teks, ikon) tetap ukurannya, jadi tidak gepeng. */
const kitPlainCache = new Map();
function kitPlain(im, file, iw, ih) {
  if (kitPlainCache.has(file)) return kitPlainCache.get(file);
  const c = document.createElement('canvas');
  c.width = iw; c.height = ih;
  const g = c.getContext('2d', { willReadFrequently: true });
  g.drawImage(im, 0, 0, iw, ih);
  const d = g.getImageData(0, 0, iw, ih).data, cols = new Uint8Array(iw), rows = new Uint8Array(ih), dif = (i, j) =>
    Math.abs(d[i] - d[j]) + Math.abs(d[i + 1] - d[j + 1]) + Math.abs(d[i + 2] - d[j + 2]) + Math.abs(d[i + 3] - d[j + 3]);
  const colD = new Float32Array(iw), rowD = new Float32Array(ih);
  for (let y = 0; y < ih; y++) for (let x = 0; x < iw; x++) {
    const i = (y * iw + x) * 4;
    if (x) colD[x] = Math.max(colD[x], dif(i, i - 4));          // beda terbesar di sepanjang kolom
    if (y) rowD[y] = Math.max(rowD[y], dif(i, i - iw * 4));
  }
  for (let x = 1; x < iw; x++) cols[x] = colD[x] < 12 ? 1 : 0;
  for (let y = 1; y < ih; y++) rows[y] = rowD[y] < 12 ? 1 : 0;
  cols[0] = cols[1]; rows[0] = rows[1];
  // Potongan polos yang terlalu pendek (< 3 px) diabaikan
  for (const a of [cols, rows]) for (let s = 0; s < a.length;) {
    let e = s; while (e < a.length && a[e] === a[s]) e++;
    if (a[s] && e - s < 3) a.fill(0, s, e);
    s = e;
  }
  const r = { cols, rows };
  kitPlainCache.set(file, r);
  return r;
}
// Satu sumbu: potongan sumber {s, len} → tujuan {d, dl}. k = skala isi (px tujuan per px sumber); selisih panjang
// dibagi rata ke potongan polos. null = tidak bisa (tidak ada / kurang area polos).
function kitAxis(plain, n, out, k) {
  const runs = [];
  for (let s = 0; s < n;) { let e = s; while (e < n && plain[e] === plain[s]) e++; runs.push({ s, len: e - s, p: plain[s] }); s = e; }
  const pl = runs.reduce((a, r) => a + (r.p ? r.len : 0), 0), delta = out - n * k;
  if (Math.abs(delta) < 0.5) return [{ s: 0, len: n, d: 0, dl: out }];
  if (!pl || pl * k + delta < 0) return null;
  let d = 0;
  return runs.map(r => { const dl = r.len * k + (r.p ? delta * r.len / pl : 0), o = { s: r.s, len: r.len, d, dl }; d += dl; return o; });
}
// Peta regangan gambar design ke ukuran W x H (px). Utamakan isi tetap seukuran sisi yang tidak diubah (area polos
// dirapatkan / diregangkan); kalau area polos tidak cukup, isi mengecil supaya muat.
function kitImgMaps(K, iw, ih, W, H) {
  const P = kitPlainCache.get(K.file);
  // Rasio sama & skala isi sama dengan skala gambar = tidak perlu diregangkan. (Rasio sama tapi lebih besar tetap
  // diregangkan: isi design tidak ikut membesar.)
  if (!P || !K.img?.h || (Math.abs(W / H - iw / ih) < 0.003 && (!K.img.k || Math.abs(K.img.k - W / iw) < 0.003))) return null;
  for (const k of [K.img.k, Math.min(W / iw, H / ih)]) {   // isi tidak pernah diperbesar otomatis
    if (!k) continue;
    const cx = kitAxis(P.cols, iw, W, k), cy = kitAxis(P.rows, ih, H, k);
    if (cx && cy) return { cx, cy };
  }
  return null;
}
// Titik di satu sumbu: sumber → tujuan, atau tujuan → sumber (inv)
function kitMapPt(segs, v, inv) {
  for (const g of segs) {
    const a = inv ? g.d : g.s, l = inv ? g.dl : g.len;
    if (v <= a + l || g === segs[segs.length - 1]) return l ? (inv ? g.s : g.d) + (v - a) / l * (inv ? g.len : g.dl) : (inv ? g.s : g.d);
  }
  return v;
}
function kitStretch(src, K, iw, ih, W, H) {
  const m = kitImgMaps(K, iw, ih, W, H);
  if (!m) return null;
  const c = document.createElement('canvas');
  c.width = Math.max(1, Math.round(W)); c.height = Math.max(1, Math.round(H));
  const g = c.getContext('2d');
  for (const ry of m.cy) {
    const y0 = Math.round(ry.d), y1 = Math.round(ry.d + ry.dl);
    if (y1 <= y0) continue;
    for (const rx of m.cx) {
      const x0 = Math.round(rx.d), x1 = Math.round(rx.d + rx.dl);
      if (x1 > x0) g.drawImage(src, rx.s, ry.s, rx.len, ry.len, x0, y0, x1 - x0, y1 - y0);
    }
  }
  return c;
}
// Bagian design dengan latar dihapus (P.key = toleransi): warna latar per baris = rata-rata piksel paling kiri & kanan
// baris itu (cocok untuk latar gradasi), piksel yang mirip jadi transparan dengan tepi halus. null = tanpa hapus latar.
const kitPartCache = new Map();
function kitPartKeyed(im, K, P, iw, ih) {
  if (!P.key) return null;
  const sig = [K.file, P.sx, P.sy, P.sw, P.sh, P.key].join('|');
  if (kitPartCache.has(sig)) return kitPartCache.get(sig);
  const x0 = Math.round(P.sx * iw), y0 = Math.round(P.sy * ih), W = Math.max(1, Math.round(P.sw * iw)), H = Math.max(1, Math.round(P.sh * ih));
  const c = document.createElement('canvas');
  c.width = W; c.height = H;
  const g = c.getContext('2d', { willReadFrequently: true });
  g.drawImage(im, x0, y0, W, H, 0, 0, W, H);
  const img = g.getImageData(0, 0, W, H), d = img.data, tol = P.key * 4.4, soft = 40;
  for (let y = 0; y < H; y++) {
    const a = y * W * 4, b = (y * W + W - 1) * 4, key = [0, 1, 2, 3].map(k => (d[a + k] + d[b + k]) / 2);
    for (let x = 0; x < W; x++) {
      const i = (y * W + x) * 4, dist = Math.hypot(d[i] - key[0], d[i + 1] - key[1], d[i + 2] - key[2], d[i + 3] - key[3]);
      if (dist <= tol) d[i + 3] = 0;
      else if (dist < tol + soft) d[i + 3] = Math.round(d[i + 3] * (dist - tol) / soft);
    }
  }
  g.putImageData(img, 0, 0);
  if (kitPartCache.size > 40) kitPartCache.clear();
  kitPartCache.set(sig, c);
  return c;
}
// Logo akun untuk template frame: logo yang dipilih (K.logo.id), atau logo pertama akun kalau yang dipilih sudah dihapus
function kitLogoItem(K) {
  const logos = (KIT.items || []).filter(it => it.kind === 'logo' && it.kit === K.kit && !it.deleted);
  return logos.find(it => it.id === K.logo?.id) || logos[0] || null;
}
// Lapisan bentuk template frame (kode, bukan gambar): kotak / panel / strip, warna polos atau gradasi, sudut membulat,
// garis tepi. top = false: di belakang gambar design, true: di depannya. Koordinat layar 1080x1920.
const kitRgba = (hex, a) => { const n = parseInt(hex.slice(1), 16); return `rgba(${n >> 16},${n >> 8 & 255},${n & 255},${a / 100})`; };
function kitShapes(g, K, top) {
  for (const S of K.shapes || []) {
    if (!!S.top !== top) continue;
    // Tepi dibulatkan ke piksel utuh: dua bentuk yang bersambung tidak menyisakan garis tipis anti-alias di sambungannya
    const x = Math.round(S.x * 1080), y = Math.round(S.y * 1920), w = Math.round((S.x + S.w) * 1080) - x, h = Math.round((S.y + S.h) * 1920) - y;
    const r = Math.min(S.r || 0, w / 2, h / 2);
    g.save();
    g.beginPath();
    if (r > 0) g.roundRect(x, y, w, h, r); else g.rect(x, y, w, h);
    let fill = kitRgba(S.c, S.a ?? 100);
    if (S.g) {
      fill = S.g === 'h' ? g.createLinearGradient(x, 0, x + w, 0) : g.createLinearGradient(0, y, 0, y + h);
      fill.addColorStop(0, kitRgba(S.c, S.a ?? 100));
      // am = opacity titik tengah (gradasi melengkung hasil ubah-jadi-kode); warna tengah = campuran kedua ujung
      if (S.am != null) {
        const m = [1, 3, 5].map(i => Math.round((parseInt(S.c.slice(i, i + 2), 16) + parseInt((S.c2 || S.c).slice(i, i + 2), 16)) / 2));
        fill.addColorStop(0.5, `rgba(${m[0]},${m[1]},${m[2]},${S.am / 100})`);
      }
      fill.addColorStop(1, kitRgba(S.c2 || S.c, S.a2 ?? 0));
    }
    g.fillStyle = fill;
    g.fill();
    if (S.bw > 0) {
      g.lineWidth = S.bw; g.strokeStyle = S.bc || '#FFFFFF';
      g.beginPath();
      const d = S.bw / 2, rr = Math.max(0, r - d);
      if (rr > 0) g.roundRect(x + d, y + d, w - S.bw, h - S.bw, rr); else g.rect(x + d, y + d, w - S.bw, h - S.bw);
      g.stroke();
    }
    g.restore();
  }
}
// Kanvas template tim. Ukuran = ukuran tampil di video 1080 (skala > 1 tidak menambah detail karena video 1080 piksel).
// K boleh diberikan langsung (pratinjau di halaman Brand kit); p = parameter grafik (text, label, c3, c5, hc, ts, ls, lh, tf, tw, ta)
// Template frame (K.frame): kanvas = layar penuh 1080x1920; gambar design, kotak teks & logo masing-masing bebas posisinya.
async function kitCanvas(p, scale = 1, K = GFX[p.type]?.kit) {
  if (!K) return document.createElement('canvas');
  // file '' = template tanpa gambar design (hanya template frame): semua visual dari lapisan bentuk, teks & logo
  const im = K.file ? await kitImage(K.file) : null;
  const iw = K.iw || im?.naturalWidth || 1080, ih = K.ih || im?.naturalHeight || 1920;
  const c = document.createElement('canvas');
  if (K.frame) {
    const f = Math.min(scale, 1), I = K.img || { x: 0.5, y: 0.5, w: 1 };
    c.width = Math.round(1080 * f); c.height = Math.round(1920 * f);
    const g = c.getContext('2d');
    g.scale(f, f);
    const box = s => ({ x: s.x * 1080, y: s.y * 1920, w: s.w * 1080, h: s.h * 1920 });
    kitShapes(g, K, false);
    await kitSlots(g, K, p, box, 'under');
    if (im && !I.off) {
      const w = I.w * 1080, h = I.h ? I.h * 1920 : w * ih / iw;
      const cut = kitCut(im, K, iw, ih);
      kitPlain(im, K.file, iw, ih);
      // Panjang / tinggi diubah: hanya latar polos / gradasi yang diregangkan, logo / teks / garis di design tetap proporsional
      g.drawImage((I.h && kitStretch(cut, K, iw, ih, w, h)) || cut, I.x * 1080 - w / 2, I.y * 1920 - h / 2, w, h);
    }
    kitShapes(g, K, true);
    // Bagian design yang dipisah (mis. teks "Source:") digambar di posisinya sendiri
    for (const P of im ? K.parts || [] : []) {
      if (P.hide) continue;
      const pc = kitPartKeyed(im, K, P, iw, ih), dx = (P.x - P.w / 2) * 1080, dy = (P.y - P.h / 2) * 1920;
      if (pc) g.drawImage(pc, dx, dy, P.w * 1080, P.h * 1920);
      else g.drawImage(im, P.sx * iw, P.sy * ih, P.sw * iw, P.sh * ih, dx, dy, P.w * 1080, P.h * 1920);
    }
    const L = !p.thumb && K.logo?.on && kitLogoItem(K);   // gambar kecil pilihan template: tanpa logo
    if (L) {
      try {
        const li = await kitImage(L.file), lw = K.logo.w * 1080, lh = lw * li.naturalHeight / li.naturalWidth;
        g.globalAlpha = (K.logo.opacity ?? 100) / 100;
        g.drawImage(li, K.logo.x * 1080 - lw / 2, K.logo.y * 1920 - lh / 2, lw, lh);
        g.globalAlpha = 1;
      } catch {}
    }
    await kitSlots(g, K, p, box, 'over');
    return p.thumb ? kitCrop(c) : c;
  }
  // Template lama: kanvas = gambar design, kotak teks dalam koordinat gambar
  const f = 1080 * (K.place?.w || 1) / iw * Math.min(scale, 1);
  c.width = Math.max(1, Math.round(iw * f)); c.height = Math.max(1, Math.round(ih * f));
  const g = c.getContext('2d');
  g.drawImage(im, 0, 0, c.width, c.height);
  g.scale(f, f);
  await kitSlots(g, K, p, s => ({ x: s.x * iw, y: s.y * ih, w: s.w * iw, h: s.h * ih }), null);
  if (!p.thumb) await kitTopLogo(g, K, iw, ih);   // gambar kecil pilihan template: tanpa logo supaya desainnya terbaca
  return p.thumb ? kitCrop(c) : c;
}
// Logo kecil di atas template (pengaturan akun: logo_on, logo_pos tl/tr, logo_w = lebar pecahan layar 1080).
// Template layar penuh: jarak dari tepi atas layar 110 px & tepi samping 48 px (area aman TikTok / Reels); lainnya 4% lebar template.
async function kitTopLogo(g, K, iw, ih) {
  const kit = (KIT.kits_all || KIT.kits || []).find(k => k.id === K.kit);
  const L = kit?.logo_on && (KIT.items || []).find(it => it.kind === 'logo' && it.kit === K.kit && !it.deleted);
  if (!L) return;
  let im;
  try { im = await kitImage(L.file); } catch { return; }
  const vk = 1080 * (K.place?.w || 1) / iw;                    // px video per px gambar desain
  const full = Math.abs(iw / ih - 9 / 16) < 0.03 && (K.place?.w || 1) >= 0.98;
  const w = Math.min(iw * 0.5, (kit.logo_w || 0.2) * 1080 / vk), h = w * im.naturalHeight / im.naturalWidth;
  const side = full ? 48 / vk : iw * 0.04, top = full ? 110 / vk : iw * 0.04;
  g.drawImage(im, kit.logo_pos === 'tr' ? iw - side - w : side, top, w, h);
}
// Gambar kecil (pilihan template): bagian transparan di tepi dipotong supaya desainnya terlihat jelas
function kitCrop(c) {
  const d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data;
  let x0 = c.width, y0 = c.height, x1 = -1, y1 = -1;
  for (let y = 0; y < c.height; y++) for (let x = 0; x < c.width; x++) if (d[(y * c.width + x) * 4 + 3] > 24) {
    if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y;
  }
  if (x1 < 0) return c;
  const o = document.createElement('canvas');
  o.width = x1 - x0 + 1; o.height = y1 - y0 + 1;
  o.getContext('2d').drawImage(c, x0, y0, o.width, o.height, 0, 0, o.width, o.height);
  return o;
}
