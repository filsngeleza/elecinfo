// Simulateur solaire (M10) : calcul instantané dans le navigateur, identique à App\Services\SolarSizing.
// Le serveur recalcule et fait foi lors de l'envoi de la demande de devis.

export function sizeSolar(p, appliances, autonomyDays, voltage, batteryType, panelWp) {
    let dayWh = 0, nightWh = 0, connectedW = 0;
    for (const a of appliances) {
        const w = Math.max(0, +a.watts || 0);
        const q = Math.max(0, parseInt(a.qty, 10) || 0);
        const hd = Math.min(24, Math.max(0, +a.hours_day || 0));
        const hn = Math.min(24 - hd, Math.max(0, +a.hours_night || 0));
        dayWh += w * q * hd;
        nightWh += w * q * hn;
        connectedW += w * q;
    }
    const dailyWh = dayWh + nightWh;
    const eff = 1 - p.losses;
    const pvWp = dailyWh > 0 ? dailyWh / (p.peak_sun_hours * eff) : 0;
    const panels = pvWp > 0 ? Math.ceil(pvWp / panelWp) : 0;
    const dod = p.battery_types[batteryType].dod;
    const storageNeed = Math.max(nightWh, dailyWh * autonomyDays);
    const batteryWh = storageNeed > 0 ? storageNeed / (dod * p.inverter_efficiency) : 0;
    const peakW = connectedW * p.simultaneity * p.surge_factor;
    let inverterKva = 0;
    if (peakW > 0) {
        inverterKva = p.inverter_sizes_kva.find((s) => s * 1000 * 0.8 >= peakW) ?? Math.ceil(peakW / 800);
    }
    let budget = null;
    if (p.prices && dailyWh > 0) {
        const base = panels * panelWp * p.prices.wp + (batteryWh / 1000) * p.prices.kwh + inverterKva * p.prices.kva;
        budget = { min: Math.round((base * 0.9) / 10) * 10, max: Math.round((base * 1.25) / 10) * 10 };
    }
    return {
        daily_kwh: dailyWh / 1000, day_kwh: dayWh / 1000, night_kwh: nightWh / 1000,
        connected_w: connectedW, peak_w: peakW, pv_wp: pvWp, panels, installed_wp: panels * panelWp,
        battery_kwh: batteryWh / 1000, battery_ah: Math.ceil(batteryWh / voltage), inverter_kva: inverterKva, budget,
    };
}

export function solarSimulator(config) {
    return {
        p: config.params,
        presets: config.presets,
        locale: config.locale,
        appliances: config.initial?.length ? config.initial : [
            { name: config.presets[0].name, watts: config.presets[0].watts, qty: 6, hours_day: 0, hours_night: 5 },
            { name: config.presets[3].name, watts: config.presets[3].watts, qty: 1, hours_day: 8, hours_night: 8 },
            { name: config.presets[2].name, watts: config.presets[2].watts, qty: 1, hours_day: 2, hours_night: 4 },
        ],
        autonomy_days: 1,
        system_voltage: 48,
        battery_type: 'lithium',
        panel_wp: config.params.panel_wp,
        showSend: false,

        get r() { return sizeSolar(this.p, this.appliances, +this.autonomy_days, +this.system_voltage, this.battery_type, +this.panel_wp); },
        get compare() {
            return Object.keys(this.p.battery_types).map((k) => ({ key: k, label: this.p.battery_types[k].label, r: sizeSolar(this.p, this.appliances, +this.autonomy_days, +this.system_voltage, k, +this.panel_wp) }));
        },
        lineWh(a) { return (+a.watts || 0) * (parseInt(a.qty, 10) || 0) * ((+a.hours_day || 0) + (+a.hours_night || 0)); },
        add(preset) {
            this.appliances.push(preset ? { name: preset.name, watts: preset.watts, qty: 1, hours_day: 4, hours_night: 2 } : { name: '', watts: 100, qty: 1, hours_day: 4, hours_night: 0 });
            this.$nextTick(() => { const rows = this.$root.querySelectorAll('[data-row-name]'); rows[rows.length - 1]?.focus(); });
        },
        remove(i) { this.appliances.splice(i, 1); },
        fmt(n, d = 0) { return new Intl.NumberFormat(this.locale === 'fr' ? 'fr-FR' : 'en-US', { maximumFractionDigits: d, minimumFractionDigits: d }).format(n); },
        get payload() {
            return JSON.stringify({ appliances: this.appliances, autonomy_days: +this.autonomy_days, system_voltage: +this.system_voltage, battery_type: this.battery_type, panel_wp: +this.panel_wp });
        },
    };
}
