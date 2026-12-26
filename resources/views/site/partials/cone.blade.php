{{-- Compoziție statică: primul cadru, rezervă fără WebGL / cu mișcare redusă / conexiune lentă. --}}
<svg class="cone-static" viewBox="0 0 300 460" role="img" aria-label="Cornet cu o cupă de înghețată" xmlns="http://www.w3.org/2000/svg">
  <defs>
    <pattern id="waffle" width="26" height="26" patternUnits="userSpaceOnUse" patternTransform="rotate(38)"><rect width="26" height="26" fill="#c98a4b"/><path d="M0 0h26M0 0v26" stroke="#9a602c" stroke-width="5"/><path d="M3 3h20M3 3v20" stroke="#e0ab70" stroke-width="1.5" fill="none"/></pattern>
    <linearGradient id="shade" x1="0" x2="1"><stop offset="0" stop-color="#fff" stop-opacity=".28"/><stop offset=".45" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#2b1a12" stop-opacity=".3"/></linearGradient>
    <radialGradient id="ground"><stop offset="0" stop-color="#2b1a12" stop-opacity=".28"/><stop offset="1" stop-color="#2b1a12" stop-opacity="0"/></radialGradient>
  </defs>
  <ellipse cx="160" cy="440" rx="95" ry="13" fill="url(#ground)"/>
  <path d="M62 196 L238 196 L156 436 Q150 444 144 436 Z" fill="url(#waffle)"/><path d="M62 196 L238 196 L156 436 Q150 444 144 436 Z" fill="url(#shade)"/>
  <path d="M54 190 Q150 172 246 190 Q250 204 238 206 Q150 190 62 206 Q50 204 54 190Z" fill="#b97a3d"/>
  <g class="scoop">
    <path d="M42 176 C30 96 86 30 152 30 C222 30 276 98 258 178 C250 204 226 198 208 206 C188 214 172 198 150 206 C128 214 112 200 92 206 C70 212 48 202 42 176Z" fill="var(--flavor, #a9b46a)"/>
    <path d="M70 150 C96 96 150 70 214 84 M58 178 C104 128 172 112 244 132 M100 60 C128 44 172 42 200 56" fill="none" stroke="var(--flavor-accent, #5c6b2a)" stroke-opacity=".28" stroke-width="7" stroke-linecap="round"/>
    <path d="M42 176 C30 96 86 30 152 30 C222 30 276 98 258 178 C250 204 226 198 208 206 C188 214 172 198 150 206 C128 214 112 200 92 206 C70 212 48 202 42 176Z" fill="url(#shade)"/>
  </g>
</svg>
