#!/usr/bin/env python3
"""Génère les classes de pages Filament (List/Create/Edit/View) pour chaque ressource déclarée."""
import os, sys
ROOT = os.path.join(os.path.dirname(__file__), '..', 'app', 'Filament', 'Resources')
# nom de ressource -> pages
SPEC = {
    'PageResource': 'lce', 'ServiceResource': 'lce', 'PostResource': 'lce', 'PostCategoryResource': 'lce', 'CaseStudyResource': 'lce',
    'PartnerResource': 'lce', 'TestimonialResource': 'lce', 'FaqResource': 'lce', 'JobOfferResource': 'lce', 'ProductResource': 'lce',
    'MediaResource': 'lce', 'ClientResource': 'lcev', 'OpportunityResource': 'lce', 'QuoteRequestResource': 'lcev', 'QuoteResource': 'lcev',
    'PriceItemResource': 'lce', 'TicketResource': 'lcev', 'SolarSimulationResource': 'lv', 'UserResource': 'lce', 'RoleResource': 'lce',
    'AuditLogResource': 'l', 'NewsletterSubscriberResource': 'l', 'CrmTaskResource': 'lce',
}
TPL = {
 'l': ('List{m}s', 'ListRecords', 'use Filament\\Actions\\CreateAction;\n', "\n    protected function getHeaderActions(): array\n    {{\n        return {create};\n    }}\n"),
 'c': ('Create{m}', 'CreateRecord', '', ''),
 'e': ('Edit{m}', 'EditRecord', 'use Filament\\Actions\\DeleteAction;\n', "\n    protected function getHeaderActions(): array\n    {{\n        return static::getResource()::editHeaderActions();\n    }}\n"),
 'v': ('View{m}', 'ViewRecord', 'use Filament\\Actions\\EditAction;\n', "\n    protected function getHeaderActions(): array\n    {{\n        return static::getResource()::viewHeaderActions();\n    }}\n"),
}
for res, pages in SPEC.items():
    m = res[:-len('Resource')]
    d = os.path.join(ROOT, res, 'Pages'); os.makedirs(d, exist_ok=True)
    for p in pages:
        cls, base, use, body = TPL[p]
        cls = cls.format(m=m)
        create = "[CreateAction::make()]" if 'c' in pages else "[]"
        path = os.path.join(d, cls + '.php')
        if os.path.exists(path) and '--force' not in sys.argv:
            continue
        open(path, 'w').write(f"""<?php

namespace App\\Filament\\Resources\\{res}\\Pages;

use App\\Filament\\Resources\\{res};
{use}use Filament\\Resources\\Pages\\{base};

class {cls} extends {base}
{{
    protected static string $resource = {res}::class;
{body.format(create=create)}}}
""")
print('ok')
