{{-- Schéma technique (style de la charte : traits 2 px, verts, bleu nuit, lime pour le flux d'énergie).
     Il explique un fonctionnement et ne représente aucune réalisation réelle. --}}
<svg viewBox="0 0 560 440" class="h-auto w-full" role="img" aria-labelledby="hero-ill-title">
    <title id="hero-ill-title">{{ __('Schéma : les panneaux solaires alimentent l\'onduleur, les batteries et le bâtiment, avec le réseau en secours.') }}</title>
    <defs>
        <linearGradient id="panelG" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#13303B"/><stop offset="1" stop-color="#0C1E26"/></linearGradient>
        <linearGradient id="cardG" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffffff" stop-opacity=".09"/><stop offset="1" stop-color="#ffffff" stop-opacity=".03"/></linearGradient>
    </defs>
    {{-- soleil --}}
    <g transform="translate(470 64)">
        <circle r="26" fill="#B4CF2B"/>
        <g stroke="#B4CF2B" stroke-width="3" stroke-linecap="round" opacity=".7">
            <path d="M0 -42v-10M0 42v10M-42 0h-10M42 0h10M-30 -30l-7 -7M30 30l7 7M-30 30l-7 7M30 -30l7 -7"/>
        </g>
    </g>
    {{-- panneaux --}}
    <g transform="translate(40 60) skewX(-14)">
        @foreach ([0, 1, 2] as $i)
            <g transform="translate({{ $i * 104 }} 0)">
                <rect width="96" height="64" rx="4" fill="url(#panelG)" stroke="#3DAE49" stroke-width="2"/>
                <path d="M32 0v64M64 0v64M0 21h96M0 43h96" stroke="#3DAE49" stroke-opacity=".45" stroke-width="1.5"/>
            </g>
        @endforeach
    </g>
    <path d="M60 150 h300" stroke="#5E6B73" stroke-width="2" stroke-linecap="round"/>
    <text x="60" y="176" fill="#A9B6BC" font-family="Inter, Arial" font-size="13">{{ __('Champ photovoltaïque') }}</text>

    {{-- flux d'énergie --}}
    <g fill="none" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
        <path d="M210 150 v40 h70 v28" stroke="#1A8C44"/>
        <path class="ei-flow" d="M210 150 v40 h70 v28" stroke="#B4CF2B" stroke-dasharray="6 14"/>
        <path d="M330 262 h62 l18 18 v40" stroke="#1A8C44"/>
        <path class="ei-flow" d="M330 262 h62 l18 18 v40" stroke="#B4CF2B" stroke-dasharray="6 14"/>
        <path d="M230 262 h-60 l-18 18 v40" stroke="#1A8C44"/>
        <path class="ei-flow ei-flow-rev" d="M230 262 h-60 l-18 18 v40" stroke="#B4CF2B" stroke-dasharray="6 14"/>
        <path d="M280 306 v70 h-40" stroke="#5E6B73" stroke-dasharray="4 6"/>
    </g>
    <circle cx="210" cy="150" r="5" fill="#3DAE49"/><circle cx="410" cy="320" r="5" fill="#3DAE49"/><circle cx="152" cy="320" r="5" fill="#3DAE49"/>

    {{-- onduleur --}}
    <g transform="translate(230 218)">
        <rect width="100" height="88" rx="10" fill="url(#cardG)" stroke="#3DAE49" stroke-width="2"/>
        <rect x="16" y="16" width="68" height="22" rx="4" fill="#0C1E26" stroke="#3DAE49" stroke-opacity=".5"/>
        <path d="M26 27 q7 -9 14 0 t14 0 t14 0" stroke="#B4CF2B" stroke-width="2" fill="none"/>
        <circle cx="30" cy="62" r="5" fill="#3DAE49"/><circle cx="50" cy="62" r="5" fill="#5E6B73"/><circle cx="70" cy="62" r="5" fill="#5E6B73"/>
    </g>
    <text x="280" y="330" text-anchor="middle" fill="#A9B6BC" font-family="Inter, Arial" font-size="13">{{ __('Onduleur hybride') }}</text>

    {{-- batteries --}}
    <g transform="translate(96 320)">
        @foreach ([0, 1] as $i)
            <g transform="translate({{ $i * 58 }} 0)">
                <rect width="50" height="78" rx="7" fill="url(#cardG)" stroke="#3DAE49" stroke-width="2"/>
                <rect x="17" y="-6" width="16" height="6" rx="2" fill="#3DAE49"/>
                <rect x="9" y="{{ 14 + $i * 10 }}" width="32" height="{{ 56 - $i * 10 }}" rx="3" fill="#1A8C44" opacity=".85"/>
            </g>
        @endforeach
    </g>
    <text x="150" y="420" text-anchor="middle" fill="#A9B6BC" font-family="Inter, Arial" font-size="13">{{ __('Stockage') }}</text>

    {{-- bâtiment --}}
    <g transform="translate(360 320)">
        <path d="M0 30 L50 0 L100 30 V96 H0 Z" fill="url(#cardG)" stroke="#3DAE49" stroke-width="2" stroke-linejoin="round"/>
        <rect x="16" y="44" width="20" height="18" rx="2" fill="#B4CF2B" opacity=".85"/>
        <rect x="64" y="44" width="20" height="18" rx="2" fill="#B4CF2B" opacity=".85"/>
        <rect x="40" y="66" width="20" height="30" rx="2" fill="#0C1E26" stroke="#3DAE49"/>
    </g>
    <text x="410" y="436" text-anchor="middle" fill="#A9B6BC" font-family="Inter, Arial" font-size="13">{{ __('Votre bâtiment') }}</text>

    {{-- réseau --}}
    <g transform="translate(196 360)" stroke="#5E6B73" stroke-width="2" fill="none" stroke-linecap="round">
        <path d="M14 0 v40 M4 10 h20 M0 22 h28"/>
    </g>
    <text x="244" y="420" fill="#5E6B73" font-family="Inter, Arial" font-size="12">{{ __('Réseau (secours)') }}</text>
</svg>
