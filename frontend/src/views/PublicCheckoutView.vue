<template>
  <main class="content public-content">
    <nav class="public-breadcrumb" aria-label="Você está aqui">
      <router-link :to="storeRoute">Loja</router-link>
      <span>/</span>
      <router-link :to="productRoute">Produto</router-link>
      <span>/</span>
      <span class="current">Checkout</span>
    </nav>

    <div v-if="loading" class="public-empty">
      <strong>Carregando checkout...</strong>
    </div>

    <div v-else-if="error" class="public-empty">
      <strong>Não foi possível abrir o checkout</strong>
      <span>{{ error }}</span>
      <router-link :to="storeRoute" class="btn btn-outline btn-sm">Voltar para a loja</router-link>
    </div>

    <div v-else-if="companyMismatch" class="public-empty">
      <strong>Esta conta pertence a outra empresa.</strong>
      <span>Saia da conta atual e entre com uma conta desta loja para continuar.</span>
      <button class="btn btn-primary" type="button" @click="switchCompanyAccount">Trocar de conta</button>
    </div>

    <header v-if="product && !pix" class="checkout-page-head">
      <p class="public-eyebrow">Checkout</p>
      <h1>Finalizar compra</h1>
    </header>

    <section v-if="product && !pix" class="checkout-shell" :inert="cardSubmitting || submitting">
      <div class="checkout-main">
        <div class="checkout-steps" aria-label="Etapas do checkout">
          <span class="checkout-step done"><b>1</b> Produto</span>
          <i></i>
          <span class="checkout-step active"><b>2</b> Pagamento</span>
          <i></i>
          <span class="checkout-step"><b>3</b> Confirmação</span>
        </div>

        <div class="checkout-card checkout-account-card">
          <div class="checkout-card-head">
            <div>
              <h2>Seus dados</h2>
              <p>Conta usada nesta compra.</p>
            </div>
            <span class="checkout-account-badge">Logado</span>
          </div>

          <div class="checkout-account-grid">
            <div>
              <span>Nome</span>
              <strong>{{ auth.user?.name || 'Conta da loja' }}</strong>
            </div>
            <div>
              <span>E-mail</span>
              <strong>{{ auth.user?.email || '—' }}</strong>
            </div>
          </div>
        </div>

        <div class="checkout-card">
          <div class="checkout-card-head">
            <div>
              <h2>Pagamento</h2>
              <p>Escolha a forma de pagamento para liberar seu acesso.</p>
            </div>
          </div>

          <div class="checkout-product">
            <div class="checkout-product-media" :style="{ background: productGrad }">
              <img v-if="product.image_url || product.image" :src="product.image_url || product.image" :alt="product.title">
              <svg v-else class="icon" width="24" height="24" viewBox="0 0 24 24"><path :d="productIcon" /></svg>
            </div>
            <div class="checkout-product-copy">
              <strong>{{ product.title }}</strong>
              <span>{{ product.access_label }}</span>
            </div>
            <span class="checkout-product-price">
              <s v-if="appliedCoupon" class="price-old">{{ formatCurrency(currentPrice) }}</s>
              {{ formatCurrency(finalPrice) }}<small v-if="product.is_subscription">/mês</small>
            </span>
          </div>

          <div v-if="!isSplitFlow" class="form-group">
            <label>Forma de pagamento</label>
            <div class="payment-options">
              <label v-if="!product.is_subscription" class="payment-option" :class="{ active: method === 'pix' }">
                <input v-model="method" type="radio" value="pix">
                <span class="payment-mark payment-mark-pix">PIX</span>
                <span class="payment-copy">
                  <strong>PIX</strong>
                  <small>Aprovação rápida</small>
                </span>
              </label>

              <label class="payment-option" :class="{ active: method === 'credit_card' }">
                <input v-model="method" type="radio" value="credit_card">
                <span class="payment-mark">
                  <svg class="icon" width="17" height="17" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18"/></svg>
                </span>
                <span class="payment-copy">
                  <strong>Cartão</strong>
                  <small>{{ product.is_subscription ? 'Cobrança mensal recorrente' : gateway?.public_key ? 'Pague sem sair do site' : 'Checkout seguro Mercado Pago' }}</small>
                </span>
              </label>
            </div>
          </div>

          <div v-if="canSplit && paidSoFar === 0" class="pay-mode" role="tablist" aria-label="Como pagar">
            <button type="button" role="tab" :aria-selected="!splitMode" :class="{ active: !splitMode }" @click="splitMode = false">
              Uma forma de pagamento
            </button>
            <button type="button" role="tab" :aria-selected="splitMode" :class="{ active: splitMode }" @click="enableSplit">
              Dividir em duas formas
            </button>
          </div>

          <div v-if="isSplitFlow" class="split-parts">
            <div v-if="paidSoFar > 0" class="split-progress">
              <div class="split-progress-text">
                <span><b>{{ formatCurrency(paidSoFar) }}</b> pagos de {{ formatCurrency(finalPrice) }}</span>
                <span>Falta <b>{{ formatCurrency(remaining) }}</b></span>
              </div>
              <div class="split-progress-bar"><i :style="{ width: `${Math.min(100, (paidSoFar / finalPrice) * 100)}%` }"></i></div>
            </div>

            <div
              v-for="part in splitParts"
              :key="part.n"
              class="split-part"
              :class="{ active: part.active, done: part.done }"
            >
              <div class="split-part-head">
                <span class="split-part-n">
                  <svg v-if="part.done" class="icon" width="13" height="13" viewBox="0 0 24 24"><path d="M5 12l4 4L19 6"/></svg>
                  <template v-else>{{ part.n }}</template>
                </span>
                <div class="split-part-title">
                  <strong>{{ part.n === 1 ? 'Primeira parte' : 'Segunda parte' }}</strong>
                  <small>{{ part.done ? 'Paga' : part.active ? 'Pague agora' : 'Depois da primeira' }}</small>
                </div>
                <b v-if="part.n === 2 || part.done" class="split-part-amount">
                  {{ part.amount === null ? '—' : formatCurrency(part.amount) }}
                </b>
              </div>

              <template v-if="!part.done">
                <div v-if="part.n === 1" class="split-amount">
                  <label for="split-amount">Quanto pagar nesta parte</label>
                  <div class="money-input">
                    <span>R$</span>
                    <input
                      id="split-amount"
                      v-model="partAmountInput"
                      inputmode="decimal"
                      autocomplete="off"
                      placeholder="0,00"
                      @blur="tidyPartAmount"
                    >
                  </div>
                  <div class="split-chips">
                    <button v-for="pct in [25, 50, 75]" :key="pct" type="button" @click="setPartPercent(pct)">{{ pct }}%</button>
                  </div>
                  <span v-if="splitError" class="form-hint coupon-error">{{ splitError }}</span>
                </div>

                <div class="split-methods" role="group" :aria-label="`Forma de pagamento da parte ${part.n}`">
                  <button type="button" :class="{ active: partMethod[part.n] === 'pix' }" @click="partMethod[part.n] = 'pix'">
                    <span class="payment-mark payment-mark-pix">PIX</span> PIX
                  </button>
                  <button type="button" :class="{ active: partMethod[part.n] === 'credit_card' }" @click="partMethod[part.n] = 'credit_card'">
                    <span class="payment-mark">
                      <svg class="icon" width="15" height="15" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18"/></svg>
                    </span>
                    Cartão
                  </button>
                </div>
              </template>
            </div>

            <p class="form-hint">O acesso é liberado quando as duas partes forem aprovadas.</p>

            <button v-if="paidSoFar > 0" type="button" class="split-refund" :disabled="refundingPaid" @click="refundPaidParts">
              {{ refundingPaid ? 'Estornando...' : `Desistir e estornar os ${formatCurrency(paidSoFar)} já pagos` }}
            </button>
          </div>

          <div v-if="method === 'pix' && !product.is_subscription" class="form-group">
            <label for="pix-cpf">CPF do pagador</label>
            <input
              id="pix-cpf"
              class="form-control"
              inputmode="numeric"
              autocomplete="off"
              maxlength="14"
              placeholder="000.000.000-00"
              :value="cpf"
              @input="onCpfInput"
            >
            <span class="form-hint">Exigido pelo Mercado Pago para gerar o PIX.</span>
          </div>

          <p v-if="!gateway" class="public-warning">Pagamento indisponível: a empresa ainda não configurou um gateway.</p>

          <div v-if="useCardBrick" class="card-brick-wrap">
            <p v-if="brickLoading" class="summary-note">Carregando formulário do cartão...</p>
            <div id="cardPaymentBrick_container"></div>
            <div class="form-group">
              <label for="card-installments">Parcelas</label>
              <select id="card-installments" v-model.number="installments" class="form-control" :disabled="cardSubmitting" @change="installmentsNotice = ''">
                <option v-for="option in installmentOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
              </select>
              <span v-if="installmentsNotice" class="form-hint coupon-error" role="status">{{ installmentsNotice }}</span>
              <span v-else-if="installmentsEstimated" class="form-hint">As opções podem mudar conforme o cartão informado.</span>
            </div>
            <button class="btn btn-primary btn-block checkout-submit" type="button" :disabled="cardSubmitting || brickLoading || installmentsLoading" @click="payWithCard">
              {{ cardSubmitting ? 'Processando...' : 'Pagar' }}
            </button>
          </div>


        </div>
      </div>

      <aside class="checkout-summary">
        <div class="checkout-summary-head">
          <p class="public-eyebrow">Resumo</p>
          <h2>Resumo da compra</h2>
        </div>

        <div class="summary-product">
          <div class="summary-product-media" :style="{ background: productGrad }">
            <img v-if="product.image_url || product.image" :src="product.image_url || product.image" :alt="product.title">
            <svg v-else class="icon" width="20" height="20" viewBox="0 0 24 24"><path :d="productIcon" /></svg>
          </div>
          <div>
            <strong>{{ product.title }}</strong>
            <span>{{ product.access_label }}</span>
          </div>
        </div>

        <ul class="summary-includes">
          <li>
            <svg class="icon" width="14" height="14" viewBox="0 0 24 24"><path d="M5 12l4 4L19 6"/></svg>
            {{ product.access_label }}
          </li>
          <li>
            <svg class="icon" width="14" height="14" viewBox="0 0 24 24"><path d="M5 12l4 4L19 6"/></svg>
            Acesso online
          </li>
        </ul>

        <div v-if="!product.is_subscription && paidSoFar === 0 && !pix" class="summary-coupon">
          <div v-if="appliedCoupon" class="coupon-tag">
            <span>
              <svg class="icon" width="14" height="14" viewBox="0 0 24 24"><path d="M5 12l4 4L19 6"/></svg>
              <b>{{ appliedCoupon.code }}</b> aplicado
            </span>
            <button type="button" class="coupon-link" @click="removeCoupon">Remover</button>
          </div>

          <template v-else>
            <button v-if="!showCoupon" type="button" class="coupon-link" @click="openCoupon">Tem um cupom de desconto?</button>

            <div v-else>
              <div class="coupon-row">
                <input
                  id="coupon"
                  ref="couponInput"
                  class="form-control"
                  v-model="coupon"
                  placeholder="Código do cupom"
                  aria-label="Código do cupom"
                  :disabled="applyingCoupon"
                  @keydown.enter.prevent="applyCoupon"
                >
                <button class="btn btn-outline" type="button" :disabled="applyingCoupon || !coupon.trim()" @click="applyCoupon">
                  {{ applyingCoupon ? 'Validando...' : 'Aplicar' }}
                </button>
              </div>
              <span v-if="couponError" class="form-hint coupon-error">{{ couponError }}</span>
            </div>
          </template>
        </div>

        <div class="summary-line">
          <span>Subtotal</span>
          <strong>{{ formatCurrency(currentPrice) }}</strong>
        </div>

        <div v-if="appliedCoupon" class="summary-line summary-discount">
          <span>Desconto ({{ appliedCoupon.code }})</span>
          <strong>-{{ formatCurrency(appliedCoupon.discount) }}</strong>
        </div>

        <div class="summary-total">
          <span>Total</span>
          <strong>{{ formatCurrency(finalPrice) }}<small v-if="product.is_subscription">/mês</small></strong>
        </div>

        <div v-if="paidSoFar > 0" class="summary-line summary-discount">
          <span>Já pago</span>
          <strong>-{{ formatCurrency(paidSoFar) }}</strong>
        </div>

        <div v-if="isSplitActive" class="summary-line">
          <span>Valor desta parte</span>
          <strong>{{ formatCurrency(payAmount) }}</strong>
        </div>

        <p v-if="product.is_subscription" class="summary-note">A primeira cobrança ocorre na autorização. Sem período de teste.</p>
        <p v-else-if="product.access_duration_days" class="summary-note">Acesso por {{ product.access_duration_days }} dias após a confirmação do pagamento.</p>
        <p v-else class="summary-note">Acesso permanente após a confirmação do pagamento.</p>

        <p v-if="useCardBrick" class="summary-note">Preencha os dados do cartão no formulário ao lado e clique em pagar.</p>
        <button v-else class="btn btn-primary btn-block checkout-submit" type="button" :disabled="submitting || !gateway || !splitReady" @click="submit">
          {{ submitting ? 'Processando...' : product.is_subscription ? 'Assinar agora' : isSplitActive ? `Pagar ${formatCurrency(payAmount)}` : 'Finalizar compra' }}
          <svg class="icon" width="16" height="16" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
        </button>

        <div class="trust-note">
          <svg class="icon" width="18" height="18" viewBox="0 0 24 24"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6z"/><path d="M9 12l2 2 4-4"/></svg>
          <div>
            <strong>Compra 100% segura</strong>
            <span>Ambiente de pagamento protegido.</span>
          </div>
        </div>
      </aside>
    </section>

    <section v-if="pix" class="pix-wrap">
      <div class="pix-card">
        <div class="pix-copy">
          <div class="checkout-steps" aria-label="Etapas do checkout">
            <span class="checkout-step done"><b>1</b> Produto</span>
            <i></i>
            <span class="checkout-step done"><b>2</b> Pagamento</span>
            <i></i>
            <span class="checkout-step active"><b>3</b> Confirmação</span>
          </div>

          <p class="public-eyebrow">Pagamento via PIX</p>
          <h1>Escaneie o QR Code</h1>
          <p class="pix-desc">O pedido será liberado automaticamente após a confirmação.</p>
          <p v-if="pixAmount !== null && pixAmount < remaining - 0.004" class="summary-note">
            Este PIX é de <b>{{ formatCurrency(pixAmount) }}</b>. Depois de pagar, volte aqui para pagar o restante
            ({{ formatCurrency(remaining - pixAmount) }}). Esta tela atualiza sozinha.
          </p>

          <div class="pix-status" :class="orderStatus">
            <span>Status do pedido</span>
            <strong>{{ orderStatusLabel }}</strong>
          </div>

          <template v-if="pix.code">
            <textarea class="form-control pix-code" readonly :value="pix.code" aria-label="Código PIX"></textarea>
            <button class="btn btn-primary" type="button" @click="copyPix">Copiar código PIX</button>
          </template>

          <p class="summary-note">Você pode fechar esta página. O acesso será liberado quando o pagamento for aprovado.</p>
          <router-link
            v-if="orderId"
            :to="publicRoute('public-pedido', { orderId })"
            class="btn btn-outline btn-sm"
          >
            Acompanhar pedido
          </router-link>
        </div>

        <div class="pix-qr">
          <img v-if="pix.qrImage" :src="pix.qrImage" alt="QR Code PIX">
          <div v-else class="pix-qr-placeholder">
            <span>QR Code</span>
            <small>Use o código PIX ao lado.</small>
          </div>
        </div>
      </div>
    </section>
  </main>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api/http';
import { paletteAt } from '../data/palette';
import { useReferral } from '../composables/useReferral';
import { useTenant } from '../composables/useTenant';
import { useAuthStore } from '../stores/auth';
import { useStorefrontStore } from '../stores/storefront';
import { useToast } from '../composables/useToast';
import { useTheme } from '../composables/useTheme';
import { loadMercadoPago } from '../utils/mercadopago';
import { formatCurrency } from '../utils/format';
import { fetchInstallments, singleInstallment } from '../utils/installments';
import { isValidCpf } from '../utils/cpf';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const storefront = useStorefrontStore();
const toast = useToast();
const { theme } = useTheme();
const referral = useReferral();
const { companySlug, publicRoute } = useTenant();

const product = ref(null);
const loading = ref(true);
const error = ref(null);
const submitting = ref(false);
const method = ref('pix');
const coupon = ref('');
const appliedCoupon = ref(null);
const applyingCoupon = ref(false);
const showCoupon = ref(false);
const couponInput = ref(null);
const couponError = ref('');
const cpf = ref('');
const pix = ref(null);
const orderId = ref(null);
const orderStatus = ref('pending');
let pollTimer = null;

// Pagamento combinado: o aluno paga o pedido em duas (ou mais) partes com formas diferentes.
const splitMode = ref(false);
const partAmountInput = ref('');
const paidSoFar = ref(0);
const pixAmount = ref(null);
let brickTimer = null;

// Checkout transparente de cartão (Card Payment Brick do Mercado Pago).
// Só é usado quando a empresa cadastrou a Public Key; sem ela, mantém o Checkout Pro (redirecionamento).
const brickLoading = ref(false);
const cardSubmitting = ref(false);
let brickController = null;

const productSlug = computed(() => String(route.params.productSlug || ''));
const fromInternal = computed(() => route.query.from === 'internal');
const storeRoute = computed(() => (
  fromInternal.value
    ? { name: 'loja' }
    : publicRoute('public-loja')
));
const productRoute = computed(() => (
  fromInternal.value
    ? { name: 'loja-produto', params: { slug: productSlug.value } }
    : publicRoute('public-produto', { productSlug: productSlug.value })
));
const gateway = computed(() => storefront.defaultGateway);
const currentPrice = computed(() => Number(product.value?.sale) > 0 ? product.value.sale : product.value?.price);
const finalPrice = computed(() => appliedCoupon.value
  ? Number(appliedCoupon.value.total)
  : Number(currentPrice.value) || 0);

const round2 = (n) => Math.round((Number(n) + Number.EPSILON) * 100) / 100;
const remaining = computed(() => Math.max(0, round2(finalPrice.value - paidSoFar.value)));
// Divisão ativa só enquanto nada foi pago; depois disso, a próxima parte é sempre o que falta.
const splitting = computed(() => splitMode.value && paidSoFar.value === 0);
const partAmount = computed(() => {
  const raw = String(partAmountInput.value).trim();
  const normalized = raw.includes(',') ? raw.replace(/\./g, '').replace(',', '.') : raw;
  const n = Number(normalized);

  return raw !== '' && Number.isFinite(n) ? round2(n) : NaN;
});
const splitError = computed(() => {
  if (!splitting.value || String(partAmountInput.value).trim() === '') {
    return '';
  }

  const n = partAmount.value;

  if (!Number.isFinite(n) || n < 1) {
    return 'Informe um valor de no mínimo R$ 1,00.';
  }

  if (n > finalPrice.value - 1) {
    return 'A primeira parte deve ser menor que o total, deixando ao menos R$ 1,00 para a segunda.';
  }

  return '';
});
const splitReady = computed(() => !splitting.value
  || (String(partAmountInput.value).trim() !== '' && splitError.value === ''));
const isSplitActive = computed(() => paidSoFar.value > 0 || (splitting.value && splitReady.value));
const payAmount = computed(() => (splitting.value && splitReady.value ? partAmount.value : remaining.value));
const canSplit = computed(() => Boolean(product.value && !product.value.is_subscription && gateway.value));
const isSplitFlow = computed(() => canSplit.value && (splitMode.value || paidSoFar.value > 0));
const partMethod = reactive({ 1: 'pix', 2: 'credit_card' });
const splitParts = computed(() => {
  const paid = paidSoFar.value > 0;

  return [
    {
      n: 1,
      done: paid,
      active: !paid,
      amount: paid ? paidSoFar.value : (splitReady.value && partAmount.value > 0 ? partAmount.value : null),
    },
    {
      n: 2,
      done: false,
      active: paid,
      amount: paid
        ? remaining.value
        : (splitReady.value && partAmount.value > 0 ? round2(finalPrice.value - partAmount.value) : null),
    },
  ];
});

// Na divisão, a forma de pagamento da parte atual é a escolhida no cartão dessa parte.
watch(
  [isSplitFlow, paidSoFar, () => partMethod[1], () => partMethod[2]],
  () => {
    if (isSplitFlow.value) {
      method.value = paidSoFar.value > 0 ? partMethod[2] : partMethod[1];
    }
  },
  { immediate: true },
);

const formatInput = (n) => round2(n).toFixed(2).replace('.', ',');

const refundingPaid = ref(false);

// Pagamento combinado incompleto (ex.: o PIX passou e o cartão falhou): devolve o que já foi pago.
async function refundPaidParts() {
  if (!orderId.value || !window.confirm(`Estornar os ${formatCurrency(paidSoFar.value)} já pagos neste pedido?`)) {
    return;
  }

  refundingPaid.value = true;

  try {
    await api.post(`/me/orders/${orderId.value}/refund`, {});
    await refreshOrder();
    splitMode.value = false;
    toast.success('Estorno solicitado. O valor será devolvido na forma de pagamento original.');
  } catch (e) {
    const firstError = e?.errors ? Object.values(e.errors).flat()[0] : null;
    toast.error(firstError || e?.message || 'Não foi possível estornar agora.');
  } finally {
    refundingPaid.value = false;
  }
}

function enableSplit() {
  splitMode.value = true;

  if (String(partAmountInput.value).trim() === '') {
    partAmountInput.value = formatInput(finalPrice.value / 2);
  }
}

function setPartPercent(pct) {
  partAmountInput.value = formatInput((finalPrice.value * pct) / 100);
}

function tidyPartAmount() {
  if (Number.isFinite(partAmount.value) && partAmount.value > 0) {
    partAmountInput.value = formatInput(partAmount.value);
  }
}
const useCardBrick = computed(() => Boolean(
  product.value
  && !product.value.is_subscription
  && method.value === 'credit_card'
  && gateway.value?.public_key
  && splitReady.value,
));
const productPalette = computed(() => paletteAt(Number(product.value?.id) || 0));
const productIcon = computed(() => productPalette.value.icon);
const productGrad = computed(() => productPalette.value.grad);
const orderStatusLabel = computed(() => ({
  pending: 'Aguardando pagamento',
  paid: 'Pagamento aprovado',
  canceled: 'Pedido cancelado',
  refunded: 'Pagamento estornado',
}[orderStatus.value] || orderStatus.value));
const companyMismatch = computed(() => auth.isAuthenticated
  && storefront.company?.id
  && Number(auth.user?.company_id) !== Number(storefront.company.id));

load();

async function load() {
  loading.value = true;
  error.value = null;

  try {
    await storefront.loadCompany(companySlug.value);
    product.value = await storefront.fetchProduct(companySlug.value, productSlug.value);

    if (product.value?.is_subscription) {
      method.value = 'credit_card';
    }
  } catch (e) {
    error.value = e?.message || 'Produto indisponível.';
  } finally {
    loading.value = false;
  }
}

// Parcelas ficam fora do Brick, que só as mostra depois de identificar o cartão.
const installments = ref(1);
const installmentOptions = ref([]);
const installmentsNotice = ref('');
const installmentsLoading = ref(false);
const installmentsEstimated = ref(true); // valores de referência, ainda não os do cartão digitado
const cardBin = ref('');
let installmentsSeq = 0;

async function loadInstallments() {
  installmentsSeq += 1;
  const seq = installmentsSeq;

  if (!useCardBrick.value) {
    installmentsLoading.value = false;
    return;
  }

  installmentsLoading.value = true;

  const amount = payAmount.value;
  const query = { publicKey: gateway.value.public_key, amount };
  let estimated = !cardBin.value;
  let options;

  try {
    options = cardBin.value
      ? await fetchInstallments({ ...query, bin: cardBin.value }).catch(() => {
        estimated = true;

        return fetchInstallments(query);
      })
      : await fetchInstallments(query);
  } catch (e) {
    // Sem consulta não dá para informar os juros: oferece só à vista.
    options = singleInstallment(amount);
  }

  if (seq !== installmentsSeq) {
    return;
  }

  installmentsLoading.value = false;
  installmentsEstimated.value = estimated;
  installmentOptions.value = options;

  if (!options.some((option) => option.value === installments.value)) {
    installmentsNotice.value = `${installments.value}x não está disponível para este pagamento. Escolha novamente.`;
    installments.value = 1;
  } else {
    installmentsNotice.value = '';
  }
}

watch([useCardBrick, payAmount, cardBin], loadInstallments);

watch(useCardBrick, async (active) => {
  if (active) {
    await nextTick();
    await mountCardBrick();
  } else {
    unmountCardBrick();
  }
});

// O valor do Brick é fixado na criação: remonta quando o valor a pagar muda (cupom, divisão, parte paga).
watch(payAmount, scheduleBrickRemount);

function scheduleBrickRemount() {
  clearTimeout(brickTimer);
  unmountCardBrick(); // o formulário antigo não pode pagar o valor novo
  brickLoading.value = true;
  brickTimer = setTimeout(async () => {
    if (useCardBrick.value) {
      await nextTick();
      await mountCardBrick();
    }
  }, 400);
}

async function refreshOrder() {
  const { data } = await api.get(`/me/orders/${orderId.value}`);

  orderStatus.value = data.data.status;
  paidSoFar.value = Number(data.data.paid_amount) || 0;

  return data.data;
}

async function openCoupon() {
  showCoupon.value = true;
  await nextTick();
  couponInput.value?.focus();
}

async function applyCoupon() {
  const code = coupon.value.trim();

  if (!code || applyingCoupon.value) {
    return;
  }

  applyingCoupon.value = true;
  couponError.value = '';

  try {
    const { data } = await api.post('/me/coupons/validate', {
      code,
      items: [{ store_product_id: product.value.id, quantity: 1 }],
    });

    appliedCoupon.value = data.data;
    orderId.value = null; // pedido pendente antigo (sem o desconto) não deve ser reaproveitado
    toast.success('Cupom aplicado!');
  } catch (e) {
    appliedCoupon.value = null;
    couponError.value = e?.message || 'Cupom inválido.';
  } finally {
    applyingCoupon.value = false;
  }
}

function removeCoupon() {
  appliedCoupon.value = null;
  couponError.value = '';
  coupon.value = '';
  showCoupon.value = false;
  orderId.value = null;
}

// Cada montagem recebe um número; se outra começar (ou o formulário for desmontado) enquanto
// a anterior ainda está sendo criada, a antiga é descartada em vez de ficar empilhada no container.
let brickSeq = 0;

function unmountCardBrick() {
  brickSeq += 1;
  cardBin.value = '';

  if (brickController) {
    try {
      brickController.unmount();
    } catch (e) {
      /* já desmontado */
    }

    brickController = null;
  }
}

function cssVar(name, fallback) {
  const value = getComputedStyle(document.documentElement).getPropertyValue(name).trim();

  return value || fallback;
}

// O formulário do cartão (Brick) é do Mercado Pago, mas aceita variáveis de estilo: usa as cores
// e o arredondamento do site (inclusive a cor da empresa) para ele não parecer um corpo estranho.
function brickCustomVariables() {
  const accent = cssVar('--accent', '#17c993');
  const border = cssVar('--border', '#22304a');

  return {
    formBackgroundColor: cssVar('--bg-card', '#141f30'),
    formPadding: '0px',
    inputBackgroundColor: cssVar('--bg-input', '#101a29'),
    textPrimaryColor: cssVar('--text-primary', '#eef2f7'),
    textSecondaryColor: cssVar('--text-secondary', '#95a3b8'),
    baseColor: accent,
    baseColorFirstVariant: accent,
    baseColorSecondVariant: accent,
    buttonTextColor: cssVar('--accent-ink', '#06281d'),
    outlinePrimaryColor: border,
    outlineSecondaryColor: border,
    inputBorderWidth: '1px',
    inputFocusedBorderWidth: '1px',
    borderRadiusSmall: '10px',
    borderRadiusMedium: '12px',
    borderRadiusLarge: '14px',
  };
}

// As criações rodam uma de cada vez: duas ao mesmo tempo renderizariam no mesmo container.
let brickChain = Promise.resolve();

function mountCardBrick() {
  unmountCardBrick();
  brickLoading.value = true;
  const seq = brickSeq;

  brickChain = brickChain.then(() => createBrick(seq));

  return brickChain;
}

async function createBrick(seq) {
  if (seq !== brickSeq) {
    return;
  }

  brickLoading.value = true;

  try {
    const MercadoPago = await loadMercadoPago();

    if (seq !== brickSeq) {
      return;
    }

    const mp = new MercadoPago(gateway.value.public_key, { locale: 'pt-BR' });

    const controller = await mp.bricks().create('cardPayment', 'cardPaymentBrick_container', {
      initialization: {
        amount: payAmount.value,
        payer: { email: auth.user?.email || '' },
      },
      customization: {
        visual: {
          hideFormTitle: true,
          hidePaymentButton: true, // o botão é da página, para as parcelas ficarem logo antes dele
          style: {
            theme: theme.value === 'dark' ? 'dark' : 'default',
            customVariables: brickCustomVariables(),
          },
        },
        // Com uma parcela só o Brick não mostra a própria lista; quem vale é o seletor da página.
        paymentMethods: { maxInstallments: 1 },
      },
      callbacks: {
        onReady: () => {
          if (seq === brickSeq) {
            brickLoading.value = false;
          }
        },
        onBinChange: (bin) => {
          if (seq === brickSeq) {
            cardBin.value = bin || '';
          }
        },
        onError: (brickError) => {
          if (seq === brickSeq) {
            brickLoading.value = false;
          }

          // Erros do Mercado Pago (chave, token do cartão, valor) antes só sumiam em silêncio.
          console.error('[Brick] erro do Mercado Pago', brickError);
        },
      },
    });

    if (seq !== brickSeq) {
      // Outra montagem começou enquanto esta era criada: descarta esta para não duplicar o formulário.
      try {
        controller.unmount();
      } catch (e) {
        /* já desmontado */
      }

      return;
    }

    brickController = controller;
  } catch (e) {
    if (seq !== brickSeq) {
      return;
    }

    brickLoading.value = false;
    toast.error(e?.message || 'Não foi possível carregar o pagamento por cartão.');
  }
}

async function ensureOrder() {
  if (orderId.value) {
    return orderId.value;
  }

  const order = await api.post('/me/orders', {
    items: [{ store_product_id: product.value.id, quantity: 1 }],
    coupon_code: appliedCoupon.value?.code || null,
    referral_code: referral.current(companySlug.value) || null,
  });

  orderId.value = order.data.data.id;

  return orderId.value;
}

async function payWithCard() {
  if (cardSubmitting.value) {
    return;
  }

  const controller = brickController;

  if (!controller) {
    toast.error('O formulário do cartão não carregou. Atualize a página e tente novamente.');
    return;
  }

  cardSubmitting.value = true;
  const chosen = installments.value;

  try {
    let formData = null;

    try {
      formData = await controller.getFormData();
    } catch (e) {
      console.error('[Brick] dados do cartão não obtidos', e);
    }

    if (!formData?.token) {
      toast.error('Confira os dados do cartão.');
      return;
    }

    // Só cobra o que o aluno viu ao clicar: se o valor ou as parcelas mudaram, ele confirma de novo.
    if (controller !== brickController || installmentsLoading.value || installments.value !== chosen) {
      toast.error('As condições do pagamento mudaram. Confira as parcelas e clique em Pagar novamente.');
      return;
    }

    await submitCard(formData, chosen);
  } finally {
    cardSubmitting.value = false;
  }
}

async function submitCard(formData, chosenInstallments) {
  if (!gateway.value) {
    toast.error('Pagamento indisponível para esta empresa.');
    return;
  }

  try {
    const id = await ensureOrder();

    const { data } = await api.post(`/me/orders/${id}/pay`, {
      gateway_id: gateway.value.id,
      method: 'credit_card',
      card_token: formData.token,
      card_payment_method_id: formData.payment_method_id,
      issuer_id: formData.issuer_id ? String(formData.issuer_id) : null,
      installments: chosenInstallments,
      device_id: window.MP_DEVICE_SESSION_ID || null,
      payer: formData.payer,
      ...(splitting.value ? { amount: payAmount.value } : {}),
    });

    if (data.data?.status === 'paid') {
      const order = await refreshOrder();

      if (order.status !== 'paid') {
        // Pagamento combinado: esta parte foi aprovada, falta o restante.
        toast.success(`Parte aprovada! Falta ${formatCurrency(remaining.value)} para liberar o acesso.`);
        installments.value = 1; // a próxima parte é outro pagamento, com outra escolha
        scheduleBrickRemount();

        return;
      }

      toast.success('Pagamento aprovado! Seu acesso foi liberado.');
    } else {
      toast.success('Pagamento em análise. Avisaremos quando for aprovado.');
    }

    await router.push(publicRoute('public-pedido', { orderId: id }));
  } catch (e) {
    const firstError = e?.errors ? Object.values(e.errors).flat()[0] : null;
    toast.error(firstError || e?.message || 'Não foi possível concluir o pagamento.');
  }
}

function onCpfInput(event) {
  const digits = String(event.target.value || '').replace(/\D/g, '').slice(0, 11);
  const masked = digits
    .replace(/^(\d{3})(\d)/, '$1.$2')
    .replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
    .replace(/\.(\d{3})(\d)/, '.$1-$2');

  cpf.value = masked;
  event.target.value = masked;
}

async function submit() {
  if (!gateway.value) {
    toast.error('Pagamento indisponível para esta empresa.');
    return;
  }

  const cpfDigits = cpf.value.replace(/\D/g, '');

  if (method.value === 'pix' && !product.value.is_subscription && !isValidCpf(cpfDigits)) {
    toast.error('Informe um CPF válido do pagador para gerar o PIX.');
    return;
  }

  submitting.value = true;

  try {
    if (product.value.is_subscription) {
      const { data } = await api.post('/me/subscriptions', {
        store_product_id: product.value.id,
        gateway_id: gateway.value.id,
        referral_code: referral.current(companySlug.value) || null,
      });

      if (data.data?.checkout_url) {
        window.location.href = data.data.checkout_url;
        return;
      }

      toast.success('Assinatura criada. Aguardando confirmação.');
      await router.push(
        fromInternal.value
          ? { name: 'dashboard' }
          : publicRoute('public-assinaturas'),
      );
      return;
    }

    await ensureOrder();

    const payment = await api.post(`/me/orders/${orderId.value}/pay`, {
      gateway_id: gateway.value.id,
      method: method.value,
      ...(splitting.value ? { amount: payAmount.value } : {}),
      ...(method.value === 'pix'
        ? {
          payer: {
            email: auth.user?.email || undefined,
            identification: { type: 'CPF', number: cpfDigits },
          },
        }
        : {}),
    });

    if (payment.data.data?.checkout_url) {
      window.location.href = payment.data.data.checkout_url;
      return;
    }

    const paymentData = payment.data.data;
    const pixData = paymentData?.pix ?? {};

    pixAmount.value = Number(paymentData?.amount) || payAmount.value;

    pix.value = {
      code: pixData.qr_code ?? null,
      qrImage: pixData.qr_code_base64
        ? `data:image/png;base64,${pixData.qr_code_base64}`
        : null,
    };

    startPolling();
  } catch (e) {
    const firstError = e?.errors ? Object.values(e.errors).flat()[0] : null;
    toast.error(firstError || e?.message || 'Não foi possível concluir a compra.');
  } finally {
    submitting.value = false;
  }
}

function startPolling() {
  stopPolling();
  pollTimer = setInterval(async () => {
    if (!orderId.value) {
      return;
    }

    try {
      const previousPaid = paidSoFar.value;
      const order = await refreshOrder();

      if (order.status === 'paid') {
        stopPolling();
        toast.success('Pagamento aprovado! Seu acesso foi liberado.');
        await router.push(publicRoute('public-pedido', { orderId: orderId.value }));
      } else if (paidSoFar.value > previousPaid) {
        // Pagamento combinado: o PIX desta parte foi aprovado; volta ao formulário para pagar o restante.
        stopPolling();
        pix.value = null;
        pixAmount.value = null;
        toast.success(`Parte aprovada! Falta ${formatCurrency(remaining.value)} para liberar o acesso.`);
      }
    } catch (e) {
      /* keep polling */
    }
  }, 5000);
}

function stopPolling() {
  if (pollTimer) {
    clearInterval(pollTimer);
    pollTimer = null;
  }
}

async function copyPix() {
  try {
    await navigator.clipboard.writeText(pix.value.code);
    toast.success('Código PIX copiado.');
  } catch (e) {
    toast.error('Não foi possível copiar o código.');
  }
}

async function switchCompanyAccount() {
  await auth.logout();
  await router.push(publicRoute('public-login', {}, { redirect: route.fullPath }));
}

onBeforeUnmount(() => {
  clearTimeout(brickTimer);
  stopPolling();
  unmountCardBrick();
});
</script>

<style scoped>
.coupon-row{display:flex;gap:10px;}
.coupon-row .form-control{flex:1;min-width:0;}
.summary-coupon{padding-bottom:14px;border-bottom:1px solid var(--border);}
.coupon-link{
  padding:0;border:0;background:none;color:var(--accent);
  font-size:12.5px;font-weight:700;cursor:pointer;text-decoration:underline;text-underline-offset:3px;
}
.coupon-tag{
  display:flex;align-items:center;justify-content:space-between;gap:12px;
  padding:10px 12px;border-radius:10px;background:var(--accent-soft);color:var(--text-primary);font-size:12.5px;
}
.coupon-tag span{display:flex;align-items:center;gap:7px;}
.coupon-tag svg{color:var(--accent);}
.coupon-ok{color:#22c55e;}
.coupon-error{color:#ff6b6b;}
.price-old{margin-right:6px;color:var(--text-muted);font-size:13px;font-weight:600;}
.summary-discount strong{color:#22c55e;}
.pay-mode{
  display:grid;grid-template-columns:1fr 1fr;gap:4px;padding:4px;
  border:1px solid var(--border);border-radius:12px;background:var(--bg-card-alt);
}
.pay-mode button{
  padding:10px 12px;border:0;border-radius:9px;background:none;cursor:pointer;
  color:var(--text-secondary);font-size:13px;font-weight:700;
}
.pay-mode button.active{background:var(--accent);color:var(--accent-ink);}
.split-parts{display:flex;flex-direction:column;gap:12px;}
.split-progress{display:flex;flex-direction:column;gap:8px;}
.split-progress-text{display:flex;justify-content:space-between;gap:12px;font-size:12.5px;color:var(--text-secondary);}
.split-progress-text b{color:var(--text-primary);}
.split-progress-bar{height:6px;border-radius:99px;background:var(--bg-card-alt);overflow:hidden;}
.split-progress-bar i{display:block;height:100%;border-radius:99px;background:var(--accent);transition:width .3s;}
.split-part{
  display:flex;flex-direction:column;gap:14px;padding:16px;
  border:1px solid var(--border);border-radius:12px;opacity:.7;
}
.split-part.active{border-color:var(--accent);opacity:1;}
.split-part.done{opacity:1;background:var(--accent-soft);border-color:transparent;}
.split-part-head{display:flex;align-items:center;gap:12px;}
.split-part-n{
  display:flex;align-items:center;justify-content:center;flex-shrink:0;width:26px;height:26px;
  border-radius:50%;background:var(--bg-card-alt);color:var(--text-muted);font-size:12px;font-weight:900;
}
.split-part.active .split-part-n,.split-part.done .split-part-n{background:var(--accent);color:var(--accent-ink);}
.split-part-title{display:flex;flex-direction:column;gap:1px;flex:1;min-width:0;}
.split-part-title strong{font-size:14px;font-weight:800;}
.split-part-title small{font-size:11.5px;color:var(--text-muted);}
.split-part-amount{font-size:15px;font-weight:800;}
.split-amount{display:flex;flex-direction:column;gap:8px;}
.split-amount label{font-size:12px;font-weight:700;color:var(--text-secondary);}
.money-input{
  display:flex;align-items:center;gap:8px;padding:0 14px;border:1px solid var(--border);
  border-radius:10px;background:var(--bg-input);
}
.money-input:focus-within{border-color:var(--accent);}
.money-input span{color:var(--text-muted);font-weight:800;}
.money-input input{
  flex:1;min-width:0;padding:12px 0;border:0;outline:0;background:none;
  color:var(--text-primary);font-size:18px;font-weight:800;
}
.split-refund{
  align-self:flex-start;padding:0;border:0;background:none;cursor:pointer;
  color:#ff6b6b;font-size:12.5px;font-weight:700;text-decoration:underline;text-underline-offset:3px;
}
.split-refund:disabled{opacity:.6;cursor:default;}
.split-chips{display:flex;gap:8px;}
.split-chips button{
  padding:6px 14px;border:1px solid var(--border);border-radius:99px;background:none;cursor:pointer;
  color:var(--text-secondary);font-size:12px;font-weight:700;
}
.split-chips button:hover{border-color:var(--accent);color:var(--text-primary);}
.split-methods{display:grid;grid-template-columns:1fr 1fr;gap:10px;}
.split-methods button{
  display:flex;align-items:center;gap:10px;padding:11px 14px;border:1px solid var(--border);
  border-radius:10px;background:none;cursor:pointer;color:var(--text-primary);font-size:13px;font-weight:700;
}
.split-methods button.active{border-color:var(--accent);background:var(--accent-soft);}
.card-brick-wrap{display:flex;flex-direction:column;gap:12px;min-width:0;}
.checkout-page-head{display:flex;flex-direction:column;gap:5px;}
.checkout-page-head h1{
  font-size:clamp(34px,3.6vw,48px);font-weight:800;line-height:1.04;letter-spacing:-.04em;
}
.checkout-shell{
  display:grid;grid-template-columns:minmax(0,1.5fr) minmax(340px,.5fr);
  gap:clamp(24px,3vw,40px);align-items:start;
}
.checkout-main{display:flex;flex-direction:column;gap:20px;min-width:0;}
.checkout-steps{display:flex;align-items:center;gap:0;flex-wrap:wrap;}
.checkout-step{
  display:inline-flex;align-items:center;gap:7px;border:0;background:none;
  color:var(--text-muted);font-size:11.5px;font-weight:700;white-space:nowrap;
}
.checkout-step b{
  display:flex;align-items:center;justify-content:center;width:20px;height:20px;
  border-radius:50%;background:var(--bg-card-alt);color:var(--text-muted);
  font-size:9.5px;font-weight:900;
}
.checkout-step.done{color:var(--text-secondary);}
.checkout-step.done b{background:var(--accent-soft);color:var(--accent);}
.checkout-step.active{color:var(--text-primary);}
.checkout-step.active b{background:var(--accent);color:var(--accent-ink);}
.checkout-steps i{flex:1;min-width:16px;max-width:70px;height:1px;margin:0 14px;background:var(--border);}
.checkout-card,.checkout-summary{
  padding:clamp(24px,3vw,38px);border:1px solid var(--border);border-radius:14px;background:var(--bg-card);
}
.checkout-card{display:flex;flex-direction:column;gap:22px;}
.checkout-card-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;}
.checkout-card-head h2{font-size:18px;font-weight:800;letter-spacing:-.02em;}
.checkout-card-head p{margin-top:4px;color:var(--text-secondary);font-size:12px;line-height:1.5;}
.checkout-account-badge{
  padding:4px 9px;border-radius:5px;background:var(--accent-soft);color:var(--accent);
  font-size:9.5px;font-weight:900;letter-spacing:.05em;text-transform:uppercase;
}
.checkout-account-grid{
  display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;
  padding:16px;border-radius:10px;background:var(--bg-card-alt);
}
.checkout-account-grid > div{display:flex;flex-direction:column;gap:3px;min-width:0;}
.checkout-account-grid span{color:var(--text-muted);font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;}
.checkout-account-grid strong{overflow:hidden;text-overflow:ellipsis;font-size:13px;font-weight:700;}
.checkout-product{
  display:grid;grid-template-columns:86px minmax(0,1fr) auto;gap:16px;align-items:center;
  padding:16px;border-radius:18px;background:var(--bg-card-alt);
}
.checkout-product-media,.summary-product-media{
  position:relative;display:flex;align-items:center;justify-content:center;overflow:hidden;
  border-radius:12px;color:#fff;
}
.checkout-product-media{width:86px;height:68px;}
.checkout-product-media img,.summary-product-media img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;}
.checkout-product-copy{display:flex;flex-direction:column;gap:4px;min-width:0;}
.checkout-product-copy strong{font-size:14.5px;line-height:1.35;}
.checkout-product-copy span{color:var(--text-muted);font-size:12px;}
.checkout-product-price{font-size:18px;font-weight:800;color:var(--accent);white-space:nowrap;letter-spacing:-.02em;}
.checkout-product-price small{font-size:10.5px;color:var(--text-muted);}
.payment-options{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;}
.payment-option{
  display:flex;align-items:flex-start;gap:12px;padding:17px;
  border:1px solid var(--border);border-radius:17px;background:var(--bg-card-alt);cursor:pointer;
  transition:border-color .15s ease,box-shadow .15s ease,background .15s ease;
}
.payment-option:hover{border-color:color-mix(in srgb,var(--accent) 45%,var(--border));}
.payment-option.active{
  border-color:var(--accent);background:color-mix(in srgb,var(--accent) 6%,var(--bg-card-alt));
  box-shadow:0 0 0 4px var(--accent-soft);
}
.payment-option input{width:16px;height:16px;margin:4px 0 0;accent-color:var(--accent);flex-shrink:0;}
.payment-mark{
  display:flex;align-items:center;justify-content:center;flex-shrink:0;
  width:42px;height:42px;border-radius:12px;background:var(--bg-card);
  border:1px solid var(--border);color:var(--accent);
}
.payment-mark-pix{font-size:10px;font-weight:900;letter-spacing:.03em;}
.payment-copy{display:flex;flex-direction:column;gap:3px;min-width:0;}
.payment-copy strong{font-size:14px;color:var(--text-primary);}
.payment-copy small{color:var(--text-muted);font-size:11.5px;line-height:1.4;}
.checkout-submit{margin-top:2px;padding:16px 22px;border-radius:14px;font-size:14px;}
.checkout-secure{
  display:flex;align-items:center;justify-content:center;gap:8px;
  color:var(--text-muted);font-size:11.5px;text-align:center;line-height:1.5;
}
.checkout-secure svg{flex-shrink:0;color:var(--accent);}
.checkout-summary{position:sticky;top:108px;display:flex;flex-direction:column;gap:16px;}
.checkout-summary-head h2{margin-top:5px;font-size:24px;font-weight:800;letter-spacing:-.025em;}
.summary-product{display:flex;align-items:center;gap:13px;padding-bottom:18px;border-bottom:1px solid var(--border);}
.summary-product-media{width:60px;height:52px;flex-shrink:0;}
.summary-product > div:last-child{display:flex;flex-direction:column;gap:4px;min-width:0;}
.summary-product strong{font-size:13.5px;line-height:1.35;}
.summary-product span{color:var(--text-muted);font-size:11.5px;}
.summary-includes{display:flex;flex-direction:column;gap:7px;margin:0;padding:0 0 14px;border-bottom:1px solid var(--border);}
.summary-includes li{display:flex;align-items:center;gap:8px;color:var(--text-secondary);font-size:11.5px;line-height:1.4;}
.summary-includes svg{flex-shrink:0;color:var(--accent);}
.summary-line,.summary-total{display:flex;align-items:center;justify-content:space-between;gap:16px;}
.summary-line{color:var(--text-secondary);font-size:13px;}
.summary-line strong{font-size:14px;color:var(--text-primary);}
.summary-total{padding-top:16px;border-top:1px solid var(--border);font-size:14px;font-weight:800;}
.summary-total strong{font-size:27px;color:var(--accent);letter-spacing:-.035em;}
.summary-total small{font-size:11px;color:var(--text-muted);}
.summary-note{margin:0;color:var(--text-muted);font-size:12px;line-height:1.6;}
.pix-wrap{display:flex;justify-content:center;}
.pix-card{
  display:grid;grid-template-columns:minmax(0,1fr) minmax(280px,.65fr);gap:clamp(32px,5vw,70px);
  width:100%;max-width:1200px;padding:clamp(26px,4vw,48px);
  border:0;border-radius:28px;background:var(--bg-card);box-shadow:0 22px 60px rgba(15,23,42,.09);
}
.pix-copy{display:flex;flex-direction:column;align-items:flex-start;gap:16px;min-width:0;}
.pix-copy h1{font-size:clamp(34px,4vw,52px);font-weight:800;line-height:1.03;letter-spacing:-.04em;}
.pix-desc{color:var(--text-secondary);font-size:14.5px;line-height:1.65;}
.pix-status{
  display:flex;align-items:center;justify-content:space-between;gap:12px;width:100%;
  padding:13px 15px;border-radius:12px;
  color:var(--text-secondary);font-size:12.5px;background:var(--bg-card-alt);
}
.pix-status strong{font-size:11px;text-transform:uppercase;letter-spacing:.05em;}
.pix-status.pending strong{color:#d9a514;}
.pix-status.paid strong{color:#22c55e;}
.pix-status.canceled strong,.pix-status.refunded strong{color:#ff6b6b;}
.pix-code{height:102px;font-size:11.5px;resize:none;}
.pix-copy .btn-primary{width:100%;padding:15px 22px;}
.pix-qr{
  display:flex;align-items:center;justify-content:center;align-self:start;
  padding:20px;border-radius:22px;background:#fff;
}
.pix-qr img{display:block;width:100%;max-width:300px;height:auto;}
.pix-qr-placeholder{
  display:flex;flex-direction:column;align-items:center;justify-content:center;gap:7px;
  width:100%;min-height:250px;color:#52627a;text-align:center;
}
.pix-qr-placeholder span{font-size:16px;font-weight:800;}
.pix-qr-placeholder small{font-size:12px;}
@media(max-width:1000px){
  .checkout-shell{grid-template-columns:minmax(0,1fr);}
  .checkout-summary{position:relative;top:0;}
}
@media(max-width:760px){
  .pix-card{grid-template-columns:1fr;}
  .pix-qr{order:-1;max-width:340px;width:100%;justify-self:center;}
}
@media(max-width:560px){
  .checkout-page-head h1{font-size:32px;}
  .checkout-card,.checkout-summary{padding:20px;border-radius:14px;}
  .checkout-account-grid{grid-template-columns:1fr;}
  .checkout-product{grid-template-columns:64px minmax(0,1fr);padding:13px;}
  .checkout-product-media{width:64px;height:56px;}
  .checkout-product-price{grid-column:1/-1;padding-top:2px;}
  .payment-options{grid-template-columns:1fr;}
  .checkout-steps i{min-width:9px;margin:0 8px;}
  .checkout-step{font-size:10px;}
  .checkout-step b{width:18px;height:18px;font-size:9px;}
}
</style>
