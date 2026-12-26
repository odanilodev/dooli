import { formatCurrency } from './format';

const INSTALLMENTS_URL = 'https://api.mercadopago.com/v1/payment_methods/installments';

const TIMEOUT_MS = 6000;

export const MAX_INSTALLMENTS = 12;

/**
 * Consulta as parcelas (com os juros da loja) direto no Mercado Pago.
 * Sem o BIN (cartão ainda não digitado) usa Visa crédito como referência; com ele, vale o cartão real.
 */
export async function fetchInstallments({ publicKey, amount, bin = null }) {
  const params = new URLSearchParams({
    public_key: publicKey,
    amount: String(amount),
    locale: 'pt-BR',
    ...(bin ? { bin } : { payment_method_id: 'visa' }),
  });
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), TIMEOUT_MS);
  let entries;

  try {
    const response = await fetch(`${INSTALLMENTS_URL}?${params}`, { signal: controller.signal });

    if (!response.ok) {
      throw new Error('Não foi possível consultar as parcelas.');
    }

    entries = await response.json();
  } finally {
    clearTimeout(timer);
  }

  const credit = entries.filter((item) => item.payment_type_id === 'credit_card');
  const matches = credit.length ? credit : entries;
  // O mesmo BIN pode ter vários emissores: só oferece as parcelas que todos aceitam.
  const others = bin ? matches.slice(1) : [];
  const options = (matches[0]?.payer_costs ?? [])
    .filter((cost) => cost.installments <= MAX_INSTALLMENTS
      && others.every((item) => item.payer_costs?.some((other) => other.installments === cost.installments)))
    .map((cost) => ({
      value: cost.installments,
      label: installmentLabel(cost, amount),
    }));

  // Cartão sem parcelamento (ex.: débito).
  return options.length ? options : singleInstallment(amount);
}

export function singleInstallment(amount) {
  return [{ value: 1, label: `1x de ${formatCurrency(amount)}` }];
}

function installmentLabel(cost, amount) {
  const base = `${cost.installments}x de ${formatCurrency(cost.installment_amount)}`;

  if (cost.installments === 1) {
    return base;
  }

  return Number(cost.total_amount) > Number(amount) + 0.01
    ? `${base} (total ${formatCurrency(cost.total_amount)})`
    : `${base} sem juros`;
}
