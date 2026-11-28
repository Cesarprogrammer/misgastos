/**
 * Cálculos financieros del lado del cliente (simuladores y herramientas).
 * Las tasas son anuales en %. Se agrega IVA (16%) a los intereses, como en México.
 */
const IVA = 1.16;

export function monthlyRate(annual, iva = true) {
    return (Number(annual) || 0) / 100 / 12 * (iva ? IVA : 1);
}

/** Tabla de amortización con pagos fijos (sistema francés). */
export function amortization(amount, months, annualRate, iva = true) {
    const r = monthlyRate(annualRate, iva);
    const n = Math.max(1, Math.round(months));
    const payment = r > 0 ? (amount * r) / (1 - Math.pow(1 + r, -n)) : amount / n;
    let balance = amount;
    const rows = [];
    for (let i = 1; i <= n; i++) {
        const interest = balance * r;
        const principal = i === n ? balance : payment - interest;
        balance -= principal;
        rows.push({ n: i, payment: principal + interest, principal, interest, balance: Math.max(0, balance) });
    }
    const total = rows.reduce((s, x) => s + x.payment, 0);
    return { payment, total, interest: total - amount, rows };
}

/**
 * Simula pagar una deuda con un pago mensual fijo.
 * Devuelve meses necesarios, intereses totales y si nunca se liquida.
 */
export function payoff(balance, annualRate, monthlyPayment, maxMonths = 600) {
    const r = monthlyRate(annualRate);
    let b = Number(balance);
    let months = 0;
    let interest = 0;
    const series = [b];
    if (monthlyPayment <= b * r) return { months: Infinity, interest: Infinity, never: true, series };
    while (b > 0.005 && months < maxMonths) {
        const i = b * r;
        interest += i;
        b = b + i - monthlyPayment;
        months++;
        series.push(Math.max(0, b));
    }
    return { months, interest, total: Number(balance) + interest, never: false, series };
}

/**
 * Simula pagar únicamente el pago mínimo (aprox. Banxico: el mayor entre
 * 1.5% del saldo + intereses con IVA, y 1.25% de la línea de crédito).
 */
export function minimumPayoff(balance, annualRate, limit, maxMonths = 600) {
    const r = monthlyRate(annualRate);
    let b = Number(balance);
    let months = 0;
    let interest = 0;
    const series = [b];
    while (b > 0.5 && months < maxMonths) {
        const i = b * r;
        const min = Math.min(b + i, Math.max(b * 0.015 + i, (Number(limit) || 0) * 0.0125, 200));
        interest += i;
        b = b + i - min;
        months++;
        series.push(Math.max(0, b));
    }
    return { months, interest, total: Number(balance) + interest, series, capped: months >= maxMonths };
}

/**
 * Estrategias de pago de deudas: 'avalancha' (mayor tasa primero) o 'bola' (menor saldo primero).
 * debts: [{ name, balance, rate, minimum }]
 */
export function debtStrategy(debts, extra, method = 'avalancha', maxMonths = 600) {
    const list = debts
        .filter((d) => d.balance > 0)
        .map((d) => ({ ...d, balance: Number(d.balance), rate: Number(d.rate), minimum: Number(d.minimum) || 0, paidOffMonth: null, interest: 0 }));
    const budget = list.reduce((s, d) => s + d.minimum, 0) + Number(extra || 0);
    let month = 0;
    let totalInterest = 0;
    const order = () => [...list].filter((d) => d.balance > 0)
        .sort((a, b) => (method === 'avalancha' ? b.rate - a.rate : a.balance - b.balance));

    while (list.some((d) => d.balance > 0.005) && month < maxMonths) {
        month++;
        // intereses del mes
        list.forEach((d) => {
            if (d.balance > 0) {
                const i = d.balance * monthlyRate(d.rate);
                d.balance += i;
                d.interest += i;
                totalInterest += i;
            }
        });
        // pagos mínimos
        let available = budget;
        list.forEach((d) => {
            if (d.balance > 0) {
                const p = Math.min(d.minimum, d.balance);
                d.balance -= p;
                available -= p;
            }
        });
        // excedente a la deuda prioritaria
        for (const d of order()) {
            if (available <= 0) break;
            const p = Math.min(available, d.balance);
            d.balance -= p;
            available -= p;
        }
        list.forEach((d) => {
            if (d.balance <= 0.005 && d.paidOffMonth === null) {
                d.balance = 0;
                d.paidOffMonth = month;
            }
        });
    }
    return { months: month, interest: totalInterest, debts: list, budget, capped: month >= maxMonths };
}

/** Interés compuesto con aportaciones mensuales. */
export function compoundGrowth(initial, monthly, annualRate, years) {
    const r = (Number(annualRate) || 0) / 100 / 12;
    let b = Number(initial) || 0;
    let contributed = b;
    const series = [{ year: 0, balance: b, contributed }];
    for (let m = 1; m <= years * 12; m++) {
        b = b * (1 + r) + Number(monthly || 0);
        contributed += Number(monthly || 0);
        if (m % 12 === 0) series.push({ year: m / 12, balance: b, contributed });
    }
    return { balance: b, contributed, earnings: b - contributed, series };
}

/** Meses necesarios para llegar a una meta ahorrando una cantidad fija. */
export function monthsToGoal(target, current, monthly, annualRate = 0) {
    const r = (Number(annualRate) || 0) / 100 / 12;
    let b = Number(current) || 0;
    let m = 0;
    if (monthly <= 0 && r === 0) return Infinity;
    while (b < target && m < 1200) {
        b = b * (1 + r) + Number(monthly);
        m++;
    }
    return m;
}
