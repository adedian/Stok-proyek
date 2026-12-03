<?php /* Ilustrasi login: pegawai membaca laporan stok + kurir membawa box. Dekoratif murni (aria-hidden pada animasi). */ ?>
<svg class="login-scene" viewBox="0 0 660 440" role="img" aria-label="Ilustrasi pegawai membaca laporan stok, sementara petugas gudang mengantar box dan laporan stok baru masuk">
  <defs>
    <linearGradient id="lsScreen" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0" stop-color="#F7FAFF"/><stop offset="1" stop-color="#E4EEFB"/>
    </linearGradient>
    <g id="lsBox">
      <rect width="56" height="54" rx="3" fill="#D6A062" stroke="#A9743A" stroke-width="1.5"/>
      <rect x="23" width="10" height="54" fill="#E8C28F"/>
      <rect x="6" y="34" width="14" height="10" rx="1.5" fill="#fff"/>
    </g>
    <g id="lsCardA">
      <rect width="70" height="86" rx="8" fill="#fff" stroke="#BFD5F2"/>
      <path d="M0 8a8 8 0 0 1 8-8h54a8 8 0 0 1 8 8v12H0z" fill="#0A66CC"/>
      <rect x="8" y="7" width="30" height="5" rx="2.5" fill="#fff" opacity=".9"/>
      <rect x="8" y="28" width="38" height="4" rx="2" fill="#D6E2F3"/>
      <circle cx="58" cy="30" r="5" fill="#22A06B"/>
      <rect x="10" y="58" width="10" height="18" rx="2" fill="#8CC8FA"/>
      <rect x="26" y="46" width="10" height="30" rx="2" fill="#0A66CC"/>
      <rect x="42" y="36" width="10" height="40" rx="2" fill="#22A06B"/>
    </g>
    <g id="lsCardB">
      <rect width="70" height="86" rx="8" fill="#fff" stroke="#BFD5F2"/>
      <path d="M0 8a8 8 0 0 1 8-8h54a8 8 0 0 1 8 8v12H0z" fill="#1E88E5"/>
      <rect x="8" y="7" width="26" height="5" rx="2.5" fill="#fff" opacity=".9"/>
      <g fill="#D6E2F3">
        <rect x="18" y="29" width="44" height="4" rx="2"/><rect x="18" y="43" width="44" height="4" rx="2"/>
        <rect x="18" y="57" width="44" height="4" rx="2"/><rect x="18" y="71" width="44" height="4" rx="2"/>
      </g>
      <g fill="#22A06B"><circle cx="11" cy="31" r="3"/><circle cx="11" cy="59" r="3"/></g>
      <g fill="#0A66CC"><circle cx="11" cy="45" r="3"/><circle cx="11" cy="73" r="3"/></g>
    </g>
    <g id="lsCardC">
      <rect width="70" height="86" rx="8" fill="#fff" stroke="#BFD5F2"/>
      <path d="M0 8a8 8 0 0 1 8-8h54a8 8 0 0 1 8 8v12H0z" fill="#0B4A9C"/>
      <rect x="8" y="7" width="34" height="5" rx="2.5" fill="#fff" opacity=".9"/>
      <polyline points="8,70 22,58 34,64 48,44 62,36" fill="none" stroke="#22A06B" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
      <rect x="8" y="28" width="22" height="4" rx="2" fill="#D6E2F3"/>
      <rect x="8" y="76" width="54" height="3" rx="1.5" fill="#E3ECF8"/>
    </g>
  </defs>

  <!-- bayangan lantai -->
  <ellipse cx="330" cy="404" rx="300" ry="8" fill="#0B2A55" opacity=".10"/>

  <!-- tanaman kiri -->
  <g class="ls-plant" aria-hidden="true">
    <path d="M26 400 L74 400 L68 352 L32 352 Z" fill="#3A3F4B"/>
    <path d="M50 352 C20 330 22 280 46 250 C60 285 66 320 50 352Z" fill="#4CAF50"/>
    <path d="M50 352 C78 335 92 295 80 262 C62 285 52 320 50 352Z" fill="#2E8B57"/>
    <path d="M50 352 C38 330 30 305 12 300 C14 325 30 345 50 352Z" fill="#66BB6A"/>
  </g>

  <!-- tanaman kanan -->
  <g class="ls-plant ls-plant-r" aria-hidden="true">
    <path d="M596 400 L636 400 L631 360 L601 360 Z" fill="#3A3F4B"/>
    <path d="M616 360 C590 330 596 285 622 262 C640 290 642 330 616 360Z" fill="#0A66CC"/>
    <path d="M616 360 C640 345 652 318 646 296 C632 312 620 335 616 360Z" fill="#3FA34D"/>
    <path d="M616 360 C604 340 590 330 580 332 C586 346 600 356 616 360Z" fill="#2E8B57"/>
  </g>

  <!-- tumpukan box (box bawah selalu ada; box atas muncul saat diletakkan) -->
  <use href="#lsBox" x="148" y="346"/>
  <use href="#lsBox" x="148" y="292" class="ls-topbox"/>

  <!-- meja + orang + kursi -->
  <g transform="translate(40 0)">
    <!-- meja -->
    <rect x="316" y="262" width="14" height="138" fill="#4A3C3A"/>
    <rect x="440" y="262" width="105" height="138" fill="#5A4A48"/>
    <rect x="452" y="284" width="81" height="40" rx="3" fill="#4A3C3A"/><rect x="480" y="300" width="26" height="5" rx="2.5" fill="#B9A89A"/>
    <rect x="452" y="332" width="81" height="40" rx="3" fill="#4A3C3A"/><rect x="480" y="348" width="26" height="5" rx="2.5" fill="#B9A89A"/>
    <rect x="300" y="250" width="250" height="12" rx="3" fill="#6A5855"/>

    <!-- monitor: laporan stok -->
    <rect x="424" y="226" width="12" height="24" fill="#2B2F3A"/>
    <rect x="406" y="246" width="48" height="5" rx="2.5" fill="#2B2F3A"/>
    <rect x="356" y="134" width="148" height="96" rx="7" fill="#2B2F3A"/>
    <rect x="362" y="140" width="136" height="84" rx="3" fill="url(#lsScreen)"/>
    <rect x="368" y="146" width="60" height="6" rx="3" fill="#0A66CC"/>
    <g class="ls-badge"><rect x="462" y="143" width="30" height="12" rx="6" fill="#22A06B"/>
      <text x="477" y="152" text-anchor="middle" font-size="7.5" font-weight="700" fill="#fff" font-family="Arial, Helvetica, sans-serif">BARU</text></g>
    <g>
      <rect class="ls-bar" x="370" y="192" width="10" height="20" rx="2" fill="#8CC8FA" style="animation-delay:0s"/>
      <rect class="ls-bar" x="386" y="178" width="10" height="34" rx="2" fill="#0A66CC" style="animation-delay:.12s"/>
      <rect class="ls-bar" x="402" y="186" width="10" height="26" rx="2" fill="#8CC8FA" style="animation-delay:.24s"/>
      <rect class="ls-bar" x="418" y="168" width="10" height="44" rx="2" fill="#0A66CC" style="animation-delay:.36s"/>
      <rect class="ls-bar" x="434" y="182" width="10" height="30" rx="2" fill="#22A06B" style="animation-delay:.48s"/>
    </g>
    <rect x="366" y="213" width="84" height="2" rx="1" fill="#D6E2F3"/>
    <g fill="#D6E2F3"><rect x="456" y="166" width="34" height="4" rx="2"/><rect x="456" y="178" width="34" height="4" rx="2"/>
      <rect x="456" y="190" width="34" height="4" rx="2"/><rect x="456" y="202" width="34" height="4" rx="2"/></g>
    <g fill="#22A06B"><circle cx="452" cy="168" r="2"/><circle cx="452" cy="192" r="2"/></g>
    <g fill="#0A66CC"><circle cx="452" cy="180" r="2"/><circle cx="452" cy="204" r="2"/></g>
    <!-- keyboard -->
    <rect x="322" y="244" width="46" height="6" rx="2" fill="#fff" stroke="#C9D2E0"/>

    <!-- kursi -->
    <rect x="214" y="214" width="18" height="90" rx="8" fill="#2F3441"/>
    <rect x="216" y="298" width="90" height="14" rx="7" fill="#2F3441"/>
    <rect x="254" y="312" width="8" height="66" fill="#3C4253"/>
    <path d="M222 384 L296 384" stroke="#3C4253" stroke-width="6" stroke-linecap="round"/>
    <circle cx="226" cy="393" r="5" fill="#1F2430"/><circle cx="258" cy="393" r="5" fill="#1F2430"/><circle cx="292" cy="393" r="5" fill="#1F2430"/>

    <!-- wanita duduk: blazer rapi, rok mini, rambut panjang bergelombang berponi -->
    <path d="M266 296 L328 296 L336 372" fill="none" stroke="#E5AC84" stroke-width="15" stroke-linecap="round" stroke-linejoin="round"/>
    <path d="M330 380 q10 -9 28 0 v5 h-6 l-2 -2 h-20z" fill="#1F2430"/>
    <path d="M258 298 L314 300 L318 372" fill="none" stroke="#F0BD97" stroke-width="16" stroke-linecap="round" stroke-linejoin="round"/>
    <path d="M306 378 q10 -9 28 0 v5 h-6 l-2 -2 h-20z" fill="#2B3040"/>
    <!-- rok mini -->
    <path d="M239 286 L284 286 L306 292 Q309 302 304 312 L241 312 Z" fill="#26325A"/>
    <path d="M247 296 L300 300" stroke="#1B2444" stroke-width="1.4" opacity=".55" fill="none"/>
    <!-- blazer -->
    <path d="M241 296 C243 270 246 240 258 222 C266 212 282 214 284 228 L286 296 Z" fill="#26325A" stroke="#1B2444" stroke-width="1.5"/>
    <path d="M268 220 L283 226 L281 250 L272 236 Z" fill="#fff"/>
    <path d="M268 220 L277 248 L271 264 L262 238 Z" fill="#1B2444"/>
    <path d="M283 226 L285 256 L277 248 L281 250 Z" fill="#1B2444"/>
    <circle cx="278" cy="272" r="1.8" fill="#C9A24B"/><circle cx="278" cy="284" r="1.8" fill="#C9A24B"/>
    <path d="M262 232 L296 268 L330 250" fill="none" stroke="#1B2444" stroke-width="16" stroke-linecap="round" stroke-linejoin="round"/>
    <path d="M262 232 L296 268 L330 250" fill="none" stroke="#26325A" stroke-width="13" stroke-linecap="round" stroke-linejoin="round"/>
    <path d="M322 253 L328 249" stroke="#fff" stroke-width="4.5" stroke-linecap="round"/>
    <circle cx="334" cy="247" r="6" fill="#F0BD97"/>
    <g class="ls-nod">
      <!-- rambut belakang: panjang, bergelombang sampai punggung -->
      <path d="M258 178 C244 184 240 200 246 212 C238 222 245 232 240 242 C236 252 247 260 253 257 C262 253 266 238 270 226 L284 210 Z" fill="#2A1F25"/>
      <rect x="266" y="206" width="12" height="14" fill="#E8B48F"/>
      <circle cx="274" cy="192" r="19" fill="#F0BD97"/>
      <!-- poni bergelombang + puncak rambut -->
      <path d="M255 192 C252 166 278 157 294 175 C296 181 293 185 289 182 C286 188 281 184 277 188 C273 192 268 186 264 190 C261 194 257 190 255 192 Z" fill="#2A1F25"/>
      <path d="M255 192 C251 176 256 166 266 162 C262 172 262 184 262 196 Z" fill="#2A1F25"/>
      <!-- sehelai rambut jatuh di bahu -->
      <path d="M262 192 C256 206 264 214 257 224 C252 233 261 240 255 249 L249 247 C254 237 246 231 250 222 C256 212 248 205 254 192 Z" fill="#2A1F25"/>
      <path d="M279 186 L289 185" stroke="#1F1418" stroke-width="1.4" stroke-linecap="round"/>
      <circle cx="287" cy="191" r="1.8" fill="#1F2430"/>
      <path d="M284 189 l4 -1.4" stroke="#1F2430" stroke-width="1" stroke-linecap="round"/>
      <circle cx="283" cy="198" r="3.2" fill="#F4A9A0" opacity=".55"/>
      <path d="M282 203 q3 1.6 6 0" fill="none" stroke="#D9515E" stroke-width="2" stroke-linecap="round"/>
    </g>
  </g>

  <!-- petugas gudang membawa box -->
  <g class="ls-worker">
    <g class="ls-leg ls-legB"><rect x="108" y="332" width="14" height="62" rx="6" fill="#26304D"/><path d="M104 396 q12 -8 28 0 v4 h-28z" fill="#161C2E"/></g>
    <g class="ls-leg ls-legA"><rect x="108" y="332" width="14" height="62" rx="6" fill="#33406B"/><path d="M104 396 q12 -8 28 0 v4 h-28z" fill="#1B2238"/></g>
    <rect x="96" y="262" width="38" height="76" rx="11" fill="#F59E0B"/>
    <rect x="96" y="292" width="38" height="6" fill="#FFE08A"/><rect x="96" y="308" width="38" height="6" fill="#FFE08A"/>
    <circle cx="116" cy="243" r="16" fill="#F0BD97"/>
    <path d="M99 241 a17 17 0 0 1 34 0z" fill="#0A66CC"/>
    <rect x="96" y="239" width="46" height="5" rx="2.5" fill="#0A5AB4"/>
    <circle cx="125" cy="247" r="1.6" fill="#1F2430"/>
    <g class="ls-free">
      <path d="M122 276 L124 318" stroke="#F59E0B" stroke-width="10" stroke-linecap="round"/>
      <circle cx="124" cy="323" r="5" fill="#F0BD97"/>
    </g>
    <g class="ls-carry">
      <path d="M126 276 L148 316" stroke="#F59E0B" stroke-width="11" stroke-linecap="round"/>
      <use href="#lsBox" x="148" y="292"/>
      <circle cx="149" cy="324" r="5.5" fill="#F0BD97"/>
    </g>
  </g>

  <!-- laporan stok baru yang muncul dari box lalu terbang ke arah login -->
  <g transform="translate(176 300)" aria-hidden="true">
    <g class="ls-card ls-c1"><use href="#lsCardA" x="-35" y="-43"/></g>
    <g class="ls-card ls-c2"><use href="#lsCardB" x="-35" y="-43"/></g>
    <g class="ls-card ls-c3"><use href="#lsCardC" x="-35" y="-43"/></g>
  </g>
</svg>
