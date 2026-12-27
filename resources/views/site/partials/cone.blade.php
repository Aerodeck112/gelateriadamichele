{{-- Compoziție statică: primul cadru, rezervă fără WebGL / cu mișcare redusă / conexiune lentă.
     Același limbaj vizual ca scena 3D și ca produsul real: vafă aurie cu relief pătrat, șervețel alb cu bandă
     închisă (fără text), o cupă pusă cu spatula. Culoarea cupei vine din variabilele CSS --flavor / --flavor-accent. --}}
<svg class="cone-static" viewBox="0 0 300 460" @if (!empty($decorative)) aria-hidden="true" focusable="false" @else role="img" aria-label="Cornet cu o cupă de înghețată" @endif xmlns="http://www.w3.org/2000/svg">
  <defs>
    <linearGradient id="shade" x1="0" x2="1"><stop offset="0" stop-color="#fff" stop-opacity=".26"/><stop offset=".45" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#2b1a12" stop-opacity=".26"/></linearGradient>
    <linearGradient id="paper-shade" x1="0" x2="1"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset=".55" stop-color="#6b5a4c" stop-opacity=".05"/><stop offset="1" stop-color="#3a2a20" stop-opacity=".3"/></linearGradient>
    <radialGradient id="ground"><stop offset="0" stop-color="#2b1a12" stop-opacity=".28"/><stop offset="1" stop-color="#2b1a12" stop-opacity="0"/></radialGradient>
    <clipPath id="cone-clip"><path d="M82 108Q150 120 218 108L176.1 262L123.9 262Z"/></clipPath>
    <clipPath id="sleeve-clip"><path d="M99 186L114 171L187 235L154 446Q151 452 149 446Z"/></clipPath>
  </defs>
  <ellipse cx="168" cy="448" rx="72" ry="9" fill="url(#ground)"/>
  {{-- vafa: alveole pătrate între inele orizontale și coaste verticale --}}
  <path d="M82 108Q150 120 218 108L176.1 262L123.9 262Z" fill="#d9a866"/>
  <g clip-path="url(#cone-clip)" fill="none" stroke-linecap="round">
    <path d="M84.5 121Q150 134.3 215.5 121M88.5 135.5Q150 148 211.5 135.5M92.4 150Q150 161.6 207.6 150M96.4 164.5Q150 175.3 203.6 164.5M100.3 179Q150 189 199.7 179M104.3 193.5Q150 202.7 195.7 193.5M108.2 208Q150 216.4 191.8 208M112.1 222.5Q150 230.1 187.9 222.5M116.1 237Q150 243.8 183.9 237M120 251.5Q150 257.5 180 251.5M84.3 106L150 358M91.1 106L150 358M101.9 106L150 358M116 106L150 358M132.4 106L150 358M150 106L150 358M167.6 106L150 358M184 106L150 358M198.1 106L150 358M208.9 106L150 358M215.7 106L150 358" stroke="#b98445" stroke-width="4.2" transform="translate(.8 1.2)"/>
    <path d="M84.5 121Q150 134.3 215.5 121M88.5 135.5Q150 148 211.5 135.5M92.4 150Q150 161.6 207.6 150M96.4 164.5Q150 175.3 203.6 164.5M100.3 179Q150 189 199.7 179M104.3 193.5Q150 202.7 195.7 193.5M108.2 208Q150 216.4 191.8 208M112.1 222.5Q150 230.1 187.9 222.5M116.1 237Q150 243.8 183.9 237M120 251.5Q150 257.5 180 251.5M84.3 106L150 358M91.1 106L150 358M101.9 106L150 358M116 106L150 358M132.4 106L150 358M150 106L150 358M167.6 106L150 358M184 106L150 358M198.1 106L150 358M208.9 106L150 358M215.7 106L150 358" stroke="#ecc88f" stroke-width="2.6"/>
    <path d="M82 108Q150 120 218 108" stroke="#c08a49" stroke-width="5"/>
    <ellipse cx="150" cy="114" rx="80" ry="14" fill="#2b1a12" fill-opacity=".2" stroke="none"/>
  </g>
  <path d="M82 108Q150 120 218 108L176.1 262L123.9 262Z" fill="url(#shade)"/>
  {{-- șervețelul: alb, cu bandă închisă, terminat într-un vârf sub cornet --}}
  <path d="M99 186L114 171L187 235L154 446Q151 452 149 446Z" fill="#f8f6f1"/>
  <g clip-path="url(#sleeve-clip)">
    <path d="M60 300L240 310L240 408L60 398Z" fill="#1f1b1a"/>
    <path d="M60 309L240 319M60 389L240 399" stroke="#f8f6f1" stroke-width="2.6" fill="none"/>
    <path d="M60 315L240 325M60 383L240 393" stroke="#f8f6f1" stroke-width=".9" fill="none"/>
    <path d="M112 352C120 334 128 334 136 354S152 374 160 354S176 336 184 356" stroke="#f8f6f1" stroke-width="3" stroke-linecap="round" fill="none"/>
    <path d="M114 171L150 300" stroke="#8a7d70" stroke-opacity=".28" stroke-width="1.2" fill="none"/>
  </g>
  <path d="M99 186L114 171L187 235L154 446Q151 452 149 446Z" fill="url(#paper-shade)"/>
  {{-- cupa: calotă netedă + „fusta” zdrențuită care atârnă peste buza cornetului --}}
  <g class="scoop">
    <path d="M68 99C60 86 74 73 92 73C96 40 122 18 155 18C190 18 212 44 214 70C227 72 244 80 248 92C250 100 242 106 234 104L228 113L221 108L214 119L205 112L196 121L187 113L177 120C160 125 140 115 124 121C108 126 92 125 80 117C72 112 70 105 68 99Z" fill="var(--flavor, #a9b46a)"/>
    <path d="M92 74C122 94 182 92 214 71M112 52C130 34 168 30 190 46" fill="none" stroke="var(--flavor-accent, #5c6b2a)" stroke-opacity=".26" stroke-width="5" stroke-linecap="round"/>
    <path d="M176 92l6 5M190 99l7-4M204 90l5 6M216 98l6-3M228 90l5 5M166 104l6 4M198 108l5-3M222 84l4 3M238 96l3-3" fill="none" stroke="var(--flavor-accent, #5c6b2a)" stroke-opacity=".38" stroke-width="2.6" stroke-linecap="round"/>
    <path d="M68 99C60 86 74 73 92 73C96 40 122 18 155 18C190 18 212 44 214 70C227 72 244 80 248 92C250 100 242 106 234 104L228 113L221 108L214 119L205 112L196 121L187 113L177 120C160 125 140 115 124 121C108 126 92 125 80 117C72 112 70 105 68 99Z" fill="url(#shade)"/>
  </g>
</svg>
