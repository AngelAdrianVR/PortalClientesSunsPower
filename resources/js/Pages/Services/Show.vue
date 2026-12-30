<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AbonoDialog from '@/Components/AbonoDialog.vue';
import { fmtMoney, fmtDate } from '@/utils/format';
import { hasPaymentPlan, isFixedPaymentPlan, NO_PLAN_MESSAGE } from '@/utils/plan';

const props = defineProps({
    service: { type: Object, required: true },
    client: { type: Object, required: true },
    installments: { type: Array, default: () => [] },
    payments: { type: Array, default: () => [] },
    abonos: { type: Array, default: () => [] },
    evidences: { type: Array, default: () => [] },
    conformity: { type: Object, default: null },
    balance: { type: Number, default: 0 },
    methods: { type: Array, default: () => [] },
});

const activeTab = ref('info');
const visibleMonitoringPasswords = ref({});

function toggleMonitoringPassword(index) {
    visibleMonitoringPasswords.value[index] = !visibleMonitoringPasswords.value[index];
}

/** ¿El proveedor ya asignó un plan de pago a este servicio? (sin plan no se puede pagar). */
const hasPlan = computed(() => hasPaymentPlan(props.service.payment_method));

/** El registro de pago solo se habilita con saldo pendiente y plan asignado. */
const canPay = computed(() => props.balance > 0 && hasPlan.value);

/** Motivo por el que el botón "Registrar abono" está deshabilitado. */
const payBlockedMessage = computed(() =>
    hasPlan.value ? 'No tienes saldo pendiente para abonar' : NO_PLAN_MESSAGE
);

const noPlanMessage = NO_PLAN_MESSAGE;

// Si llega con ?pagar=1&monto=… (botones "Pagar" del panel) se abre el registro de abono.
const payQuery = new URLSearchParams(window.location.search);
const abonoVisible = ref(payQuery.get('pagar') === '1' && canPay.value);
const suggestedAmount = ref(null);

/** Próxima cuota pendiente de la proyección (la primera sin pago). */
function nextPendingInstallment() {
    return props.installments.find((i) => !['paid', 'on_time'].includes(i.status)) || null;
}

/**
 * Monto fijo de la próxima cuota pendiente cuando el plan es de mensualidades
 * fijas (3/6/9/12 MSI): total con interés si la cuota está vencida, monto base si no.
 */
function fixedPlanSuggestedAmount() {
    if (!isFixedPaymentPlan(props.service.payment_method)) {
        return null;
    }

    const pending = nextPendingInstallment();

    if (!pending) {
        return null;
    }

    return pending.days_late > 0 ? Number(pending.total_with_interest) : Number(pending.amount);
}

suggestedAmount.value = Number(payQuery.get('monto')) > 0 ? Number(payQuery.get('monto')) : fixedPlanSuggestedAmount();

/**
 * Cuota de la proyección a la que se aplicará el abono: el ERP la usa al validar
 * para vincular el pago a la mensualidad correspondiente (nota "Pago N").
 */
const abonoInstallmentNumber = ref(nextPendingInstallment()?.installment_number ?? null);

/** ¿El monto sugerido incluye interés moratorio? (muestra la nota en el diálogo). */
const abonoIncludesInterest = ref(Number(nextPendingInstallment()?.interest || 0) > 0);

function openAbono() {
    if (!canPay.value) {
        return;
    }

    suggestedAmount.value = fixedPlanSuggestedAmount();
    abonoInstallmentNumber.value = nextPendingInstallment()?.installment_number ?? null;
    abonoIncludesInterest.value = Number(nextPendingInstallment()?.interest || 0) > 0;
    abonoVisible.value = true;
}

const totalPaid = computed(() => Math.max(0, props.service.total_amount - props.balance));
const overdueInterest = computed(() => props.installments.reduce((sum, i) => sum + Number(i.interest || 0), 0));
const evidenceCount = computed(() => props.evidences.reduce((sum, e) => sum + (e.media?.length || 0), 0));

function evidenceImages(evidence) {
    return (evidence.media || []).filter((media) => media.is_image).map((media) => media.url);
}

function evidenceImageIndex(evidence, media) {
    return evidenceImages(evidence).indexOf(media.url);
}

function statusTag(status) {
    if (status === 'Completado') return 'success';
    if (status === 'Facturado') return 'info';

    return 'primary';
}

function installmentMeta(status) {
    switch (status) {
        case 'paid':
            return { type: 'success', label: 'Pagada' };
        case 'on_time':
            return { type: 'success', label: 'Pagada a tiempo' };
        case 'upcoming':
            return { type: 'info', label: 'Por vencer' };
        case 'pending':
            return { type: 'warning', label: 'Pendiente' };
        case 'late':
            return { type: 'warning', label: 'Vencida' };
        default:
            return { type: 'danger', label: 'Vencida +10 días' };
    }
}

function abonoTag(status) {
    if (status === 'Completado') return { type: 'success', label: 'Completado' };
    if (status === 'Rechazado') return { type: 'danger', label: 'Rechazado' };

    return { type: 'warning', label: 'En revisión' };
}

function onAbonoSuccess() {
    abonoVisible.value = false;
    router.reload({ only: ['payments', 'abonos', 'balance'], preserveScroll: true });
}

/** Abre el estado de cuenta de este servicio en una pestaña nueva (sin AppLayout). */
function openStatement() {
    window.open(route('statement.view') + '?servicio=' + props.service.id, '_blank');
}

/** Formato de conformidad: abrir la página pública del ERP (ver / firmar / PDF). */
function openConformityFormat(url = null) {
    const target = url || props.conformity?.public_url;

    if (!target) {
        return;
    }

    window.open(target, '_blank', 'noopener,noreferrer');
}

function formatQuantity(value) {
    const number = Number(value || 0);

    return Number.isInteger(number)
        ? number.toString()
        : number.toFixed(2).replace(/0+$/, '').replace(/\.$/, '');
}
</script>

<template>
    <Head :title="service.service_number" />

    <AppLayout :title="service.service_number">
        <div class="show-header">
            <div class="show-header-left">
                <Link :href="route('services.index')" class="back-link">
                    <el-icon><ArrowLeft /></el-icon>
                    Volver a servicios
                </Link>
                <div class="show-title-row">
                    <h2 class="show-title">{{ service.service_number }}</h2>
                    <el-tag :type="statusTag(service.status)" size="small">{{ service.status }}</el-tag>
                </div>
            </div>

            <el-button type="primary" plain class="statement-link" @click="openStatement">
                <el-icon><Download /></el-icon>
                Ver estado de cuenta
            </el-button>
        </div>

        <el-alert
            v-if="balance > 0 && hasPlan"
            type="info"
            show-icon
            :closable="false"
            class="balance-alert"
        >
            <template #title>
                Saldo pendiente de este servicio: <strong>{{ fmtMoney(balance) }}</strong>
            </template>
            Puedes registrar abonos desde la pestaña Pagos; quedarán en revisión hasta que la empresa valide el comprobante.
        </el-alert>

        <el-alert
            v-else-if="balance > 0 && !hasPlan"
            type="warning"
            show-icon
            :closable="false"
            class="balance-alert"
        >
            <template #title>
                Saldo pendiente de este servicio: <strong>{{ fmtMoney(balance) }}</strong>
            </template>
            {{ noPlanMessage }}
        </el-alert>

        <!-- Indicador vistoso cuando el formato de conformidad está pendiente de firma -->
        <div v-if="conformity && conformity.needs_signature" class="conformity-banner">
            <div class="conformity-banner-icon">
                <el-icon :size="26"><EditPen /></el-icon>
            </div>
            <div class="conformity-banner-body">
                <h3>Formato de conformidad pendiente de firma</h3>
                <p>
                    Revisa los materiales de tu instalación y firma tu conformidad para completar tu expediente.
                </p>
            </div>
            <el-button
                type="warning"
                size="large"
                class="conformity-banner-btn"
                :disabled="!conformity.public_url"
                @click="openConformityFormat()"
            >
                <el-icon><EditPen /></el-icon>
                Firmar formato
            </el-button>
        </div>

        <el-card shadow="never" class="panel">
            <el-tabs v-model="activeTab">
                <el-tab-pane label="Información" name="info">
                    <div class="info-scroll">
                        <el-descriptions :column="2" border size="default" class="info-desc">
                            <el-descriptions-item label="Cliente">{{ client.name }}</el-descriptions-item>
                            <el-descriptions-item label="RFC">{{ client.tax_id || '—' }}</el-descriptions-item>
                            <el-descriptions-item label="Tipo de sistema">{{ service.system_type || '—' }}</el-descriptions-item>
                            <el-descriptions-item label="Tarifa CFE">{{ service.rate_type || '—' }}</el-descriptions-item>
                            <el-descriptions-item label="Fecha de inicio">{{ fmtDate(service.start_date) }}</el-descriptions-item>
                            <el-descriptions-item label="Fecha de término">{{ fmtDate(service.completion_date) }}</el-descriptions-item>
                            <el-descriptions-item label="Plan de pago">{{ service.payment_method || '—' }}</el-descriptions-item>
                            <el-descriptions-item label="Anticipo">{{ fmtMoney(service.down_payment) }}</el-descriptions-item>
                            <el-descriptions-item label="Capacidad total">{{ service.total_capacity ? `${service.total_capacity} kW` : '—' }}</el-descriptions-item>
                            <el-descriptions-item label="Paneles">{{ service.number_of_units ? `${service.number_of_units} módulos de ${service.unit_capacity} W` : '—' }}</el-descriptions-item>
                            <el-descriptions-item label="Voltaje">{{ service.voltage || '—' }}</el-descriptions-item>
                            <el-descriptions-item label="Número de medidor">{{ service.meter_number || '—' }}</el-descriptions-item>
                            <el-descriptions-item label="Dirección de instalación" :span="2">
                                {{ service.installation_address }}
                            </el-descriptions-item>
                            <el-descriptions-item label="Contrato">
                                <template v-if="service.contract">
                                    <el-tag size="small" :type="service.contract.status === 'Firmado' ? 'success' : 'info'">
                                        {{ service.contract.status }}
                                    </el-tag>
                                    <a
                                        v-if="service.contract.signed_url"
                                        :href="service.contract.signed_url"
                                        target="_blank"
                                        class="contract-link"
                                    >
                                        Ver contrato firmado
                                    </a>
                                    <span v-else class="muted"> — aún no firmado</span>
                                </template>
                                <span v-else class="muted">No disponible</span>
                            </el-descriptions-item>
                            <el-descriptions-item label="Costo total">
                                <strong>{{ fmtMoney(service.total_amount) }}</strong>
                            </el-descriptions-item>
                        </el-descriptions>

                        <!-- Sitios de monitoreo -->
                        <div
                            v-for="(credentials, index) in service.monitoring_credentials || []"
                            :key="index"
                            class="monitoring-card"
                        >
                            <div class="monitoring-head">
                                <div class="monitoring-head-left">
                                    <div class="monitoring-icon">
                                        <el-icon :size="20"><Monitor /></el-icon>
                                    </div>
                                    <div>
                                        <h3 class="monitoring-title">Sistema de monitoreo</h3>
                                        <p class="monitoring-subtitle">
                                            {{ credentials.page_name }}
                                        </p>
                                    </div>
                                </div>
                                <a
                                    v-if="credentials.url"
                                    :href="credentials.url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="monitoring-link"
                                >
                                    Abrir plataforma
                                    <el-icon><TopRight /></el-icon>
                                </a>
                            </div>

                            <el-descriptions :column="2" border size="small" class="monitoring-desc">
                                <el-descriptions-item label="Página">
                                    {{ credentials.page_name }}
                                </el-descriptions-item>
                                <el-descriptions-item label="Usuario">
                                    {{ credentials.username }}
                                </el-descriptions-item>
                                <el-descriptions-item label="Contraseña">
                                    <span class="monitoring-password">
                                        {{ visibleMonitoringPasswords[index] ? credentials.password : '••••••••' }}
                                    </span>
                                    <el-button
                                        link
                                        type="primary"
                                        size="small"
                                        @click="toggleMonitoringPassword(index)"
                                    >
                                        <el-icon>
                                            <component :is="visibleMonitoringPasswords[index] ? 'Hide' : 'View'" />
                                        </el-icon>
                                        <span class="ml-1">{{ visibleMonitoringPasswords[index] ? 'Ocultar' : 'Mostrar' }}</span>
                                    </el-button>
                                </el-descriptions-item>
                                <el-descriptions-item v-if="credentials.url" label="Link">
                                    <a
                                        :href="credentials.url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="monitoring-url"
                                    >
                                        {{ credentials.url }}
                                    </a>
                                </el-descriptions-item>
                            </el-descriptions>
                        </div>
                    </div>
                </el-tab-pane>

                <el-tab-pane label="Estado de cuenta" name="statement">
                    <el-table :data="installments" size="default" class="statement-table">
                        <el-table-column prop="installment_number" label="#" width="50" />
                        <el-table-column prop="label" label="Concepto" min-width="160" show-overflow-tooltip />
                        <el-table-column label="Vencimiento" width="120">
                            <template #default="{ row }">{{ fmtDate(row.projected_date) }}</template>
                        </el-table-column>
                        <el-table-column label="Monto" align="right" width="130">
                            <template #default="{ row }">{{ fmtMoney(row.amount) }}</template>
                        </el-table-column>
                        <el-table-column label="Estatus" width="150">
                            <template #default="{ row }">
                                <el-tag :type="installmentMeta(row.status).type" size="small">
                                    {{ installmentMeta(row.status).label }}
                                </el-tag>
                            </template>
                        </el-table-column>
                        <el-table-column label="Interés" align="right" width="120">
                            <template #default="{ row }">
                                <span :class="{ 'interest-positive': row.interest > 0 }">{{ fmtMoney(row.interest) }}</span>
                            </template>
                        </el-table-column>
                        <el-table-column label="Total a pagar" align="right" width="140">
                            <template #default="{ row }">{{ fmtMoney(row.total_with_interest) }}</template>
                        </el-table-column>
                    </el-table>

                    <el-empty v-if="!installments.length" description="Este servicio no tiene cuotas registradas" />

                    <div class="statement-totals">
                        <div class="total-item">
                            <span class="total-label">Costo total</span>
                            <span class="total-value">{{ fmtMoney(service.total_amount) }}</span>
                        </div>
                        <div class="total-item">
                            <span class="total-label">Pagado a capital</span>
                            <span class="total-value">{{ fmtMoney(totalPaid) }}</span>
                        </div>
                        <div class="total-item">
                            <span class="total-label">Saldo pendiente</span>
                            <span class="total-value balance-value">{{ fmtMoney(balance) }}</span>
                        </div>
                        <div class="total-item" v-if="overdueInterest > 0">
                            <span class="total-label">Interés moratorio acumulado</span>
                            <span class="total-value interest-total">{{ fmtMoney(overdueInterest) }}</span>
                        </div>
                    </div>

                    <el-button type="primary" plain @click="openStatement">
                        <el-icon><Download /></el-icon>
                        Ver estado de cuenta
                    </el-button>
                </el-tab-pane>

                <el-tab-pane name="payments">
                    <template #label>
                        Pagos
                        <el-badge v-if="abonos.length" :value="abonos.length" class="tab-badge" />
                    </template>

                    <div class="payments-actions">
                        <el-tooltip :disabled="canPay" :content="payBlockedMessage" placement="top">
                            <span>
                                <el-button type="primary" :disabled="!canPay" @click="openAbono">
                                    <el-icon><Plus /></el-icon>
                                    Registrar abono
                                </el-button>
                            </span>
                        </el-tooltip>
                    </div>

                    <h3 class="section-title">Abonos registrados desde el portal</h3>
                    <el-table :data="abonos" size="small">
                        <el-table-column label="Registrado" width="140">
                            <template #default="{ row }">{{ row.created_at }}</template>
                        </el-table-column>
                        <el-table-column label="Fecha del pago" width="120">
                            <template #default="{ row }">{{ fmtDate(row.payment_date) }}</template>
                        </el-table-column>
                        <el-table-column label="Monto" align="right" width="120">
                            <template #default="{ row }">{{ fmtMoney(row.amount) }}</template>
                        </el-table-column>
                        <el-table-column prop="method" label="Método" width="120" />
                        <el-table-column prop="reference" label="Referencia" min-width="120" show-overflow-tooltip />
                        <el-table-column label="Estatus" width="170">
                            <template #default="{ row }">
                                <el-tag :type="abonoTag(row.status).type" size="small">
                                    {{ abonoTag(row.status).label }}
                                </el-tag>
                                <p v-if="row.rejection_reason" class="reject-reason">
                                    {{ row.rejection_reason }}
                                </p>
                            </template>
                        </el-table-column>
                        <el-table-column label="Comprobante" width="110" align="center">
                            <template #default="{ row }">
                                <a v-if="row.receipt_url" :href="row.receipt_url" target="_blank" rel="noopener">
                                    <el-button link type="primary" size="small">Ver</el-button>
                                </a>
                                <span v-else class="muted">—</span>
                            </template>
                        </el-table-column>
                    </el-table>
                    <el-empty v-if="!abonos.length" description="Aún no registras abonos" :image-size="70" />

                    <h3 class="section-title">Pagos validados</h3>
                    <el-table :data="payments" size="small">
                        <el-table-column label="Fecha" width="120">
                            <template #default="{ row }">{{ fmtDate(row.payment_date) }}</template>
                        </el-table-column>
                        <el-table-column label="Monto" align="right" width="120">
                            <template #default="{ row }">{{ fmtMoney(row.amount) }}</template>
                        </el-table-column>
                        <el-table-column label="Interés" align="right" width="110">
                            <template #default="{ row }">
                                <span class="muted">{{ fmtMoney(row.interest_amount) }}</span>
                            </template>
                        </el-table-column>
                        <el-table-column prop="method" label="Método" width="120" />
                        <el-table-column prop="reference" label="Referencia" min-width="120" show-overflow-tooltip />
                        <el-table-column prop="notes" label="Notas" min-width="140" show-overflow-tooltip>
                            <template #default="{ row }">
                                <span v-if="row.notes">{{ row.notes }}</span>
                                <span v-else class="muted">—</span>
                            </template>
                        </el-table-column>
                        <el-table-column label="Comprobante" width="110" align="center">
                            <template #default="{ row }">
                                <a v-if="row.receipt_url" :href="row.receipt_url" target="_blank" rel="noopener">
                                    <el-button link type="primary" size="small">Ver</el-button>
                                </a>
                                <span v-else class="muted">—</span>
                            </template>
                        </el-table-column>
                    </el-table>
                    <el-empty v-if="!payments.length" description="Sin pagos validados" :image-size="70" />
                </el-tab-pane>

                <el-tab-pane name="evidences">
                    <template #label>
                        Evidencias
                        <el-badge v-if="evidenceCount" :value="evidenceCount" class="tab-badge" />
                    </template>

                    <div v-if="evidences.length" class="evidence-list">
                        <div v-for="evidence in evidences" :key="evidence.id" class="evidence-card">
                            <div class="evidence-head">
                                <h3 class="evidence-title">{{ evidence.title }}</h3>
                                <p v-if="evidence.comment" class="evidence-description">{{ evidence.comment }}</p>
                                <p v-else-if="evidence.description" class="evidence-description">{{ evidence.description }}</p>
                            </div>

                            <div class="evidence-grid">
                                <div v-for="media in evidence.media" :key="media.id" class="evidence-item">
                                    <el-image
                                        v-if="media.is_image"
                                        :src="media.url"
                                        :preview-src-list="evidenceImages(evidence)"
                                        :initial-index="evidenceImageIndex(evidence, media)"
                                        fit="cover"
                                        class="evidence-image"
                                        preview-teleported
                                        hide-on-click-modal
                                    >
                                        <template #error>
                                            <div class="evidence-fallback">
                                                <el-icon :size="24"><Picture /></el-icon>
                                                <span>Sin vista previa</span>
                                            </div>
                                        </template>
                                    </el-image>
                                    <a
                                        v-else
                                        :href="media.url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="evidence-file"
                                    >
                                        <el-icon :size="24"><Document /></el-icon>
                                        <span>{{ media.file_name }}</span>
                                    </a>
                                    <p v-if="media.is_image" class="evidence-filename">{{ media.file_name }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <el-empty
                        v-else
                        description="Aún no hay evidencias fotográficas registradas para este servicio"
                        :image-size="80"
                    />
                </el-tab-pane>

                <el-tab-pane v-if="conformity" name="conformity">
                    <template #label>
                        Formato de conformidad
                        <span v-if="conformity.needs_signature" class="conformity-tab-dot" aria-hidden="true"></span>
                    </template>

                    <!-- Pending de firma: llamada a la acción -->
                    <div v-if="conformity.needs_signature" class="conformity-cta">
                        <div class="conformity-cta-icon">
                            <el-icon :size="28"><EditPen /></el-icon>
                        </div>
                        <div class="conformity-cta-text">
                            <h3>Falta tu firma en el formato de conformidad</h3>
                            <p>
                                El despiece de materiales de tu instalación ya está aprobado. Revisa el listado y
                                firma tu conformidad; puedes hacerlo desde cualquier dispositivo.
                            </p>
                        </div>
                        <el-button
                            type="warning"
                            size="large"
                            class="conformity-cta-btn"
                            :disabled="!conformity.public_url"
                            @click="openConformityFormat()"
                        >
                            <el-icon><EditPen /></el-icon>
                            Firmar formato de conformidad
                        </el-button>
                    </div>

                    <!-- Ya firmado -->
                    <div v-else-if="conformity.is_signed" class="conformity-status conformity-status-signed">
                        <el-icon :size="22"><CircleCheck /></el-icon>
                        <div>
                            <strong>Formato de conformidad firmado</strong>
                            <p>
                                Firmado por {{ conformity.client_signature?.signer_name || client.name }}
                                <span v-if="conformity.client_signature?.signed_at">
                                    · {{ conformity.client_signature.signed_at }}
                                </span>
                            </p>
                        </div>
                    </div>

                    <!-- Aún en revisión interna -->
                    <div v-else class="conformity-status conformity-status-pending">
                        <el-icon :size="22"><Clock /></el-icon>
                        <div>
                            <strong>Formato en preparación</strong>
                            <p>
                                El equipo de Sun's Power MX está revisando el despiece. Cuando esté aprobado podrás
                                firmarlo desde aquí.
                            </p>
                        </div>
                    </div>

                    <h3 class="section-title">Materiales y productos utilizados</h3>
                    <el-table :data="conformity.items" size="small" class="conformity-table">
                        <el-table-column label="Concepto" min-width="200">
                            <template #default="{ row }">
                                <strong>{{ row.name }}</strong>
                                <div v-if="row.sku" class="conformity-sku">{{ row.sku }}</div>
                            </template>
                        </el-table-column>
                        <el-table-column label="Cantidad" align="right" width="110">
                            <template #default="{ row }">{{ formatQuantity(row.quantity) }}</template>
                        </el-table-column>
                        <el-table-column prop="unit_label" label="Unidad" width="110" />
                    </el-table>
                    <el-empty
                        v-if="!conformity.items?.length"
                        description="Sin materiales registrados en el despiece"
                        :image-size="70"
                    />

                    <div v-if="conformity.totals_by_unit?.length" class="conformity-totals">
                        <span class="conformity-totals-label">Totales:</span>
                        <el-tag
                            v-for="total in conformity.totals_by_unit"
                            :key="total.unit"
                            type="success"
                            effect="light"
                            round
                        >
                            {{ formatQuantity(total.quantity) }} {{ total.unit_label }}
                        </el-tag>
                    </div>

                    <div class="conformity-observations">
                        <strong>Observaciones:</strong>
                        <template v-if="conformity.client_signature">
                            {{
                                conformity.client_signature.no_observations
                                    ? 'Sin observaciones'
                                    : (conformity.client_signature.notes || 'Sin observaciones')
                            }}
                        </template>
                        <span v-else class="muted"> Pendiente de registrar al firmar</span>
                    </div>

                    <div class="conformity-signatures">
                        <div class="conformity-signature-card">
                            <div class="conformity-signature-role">Cliente</div>
                            <p>
                                <strong>Nombre:</strong>
                                {{ conformity.client_signature?.signer_name || client.name }}
                            </p>
                            <div v-if="conformity.client_signature?.signature_url" class="conformity-signature-img-wrap">
                                <img
                                    :src="conformity.client_signature.signature_url"
                                    alt="Firma del cliente"
                                    class="conformity-signature-img"
                                />
                            </div>
                            <p v-if="conformity.client_signature?.signed_at" class="muted">
                                {{ conformity.client_signature.signed_at }}
                            </p>
                            <p v-else class="muted">Pendiente de firma</p>
                        </div>

                        <div class="conformity-signature-card">
                            <div class="conformity-signature-role">Por Sun's Power MX</div>
                            <p>
                                <strong>Nombre y puesto:</strong>
                                {{ conformity.spmx_signature?.name || '—' }}
                                <template v-if="conformity.spmx_signature?.position">
                                    · {{ conformity.spmx_signature.position }}
                                </template>
                            </p>
                            <div v-if="conformity.spmx_signature?.signature_url" class="conformity-signature-img-wrap">
                                <img
                                    :src="conformity.spmx_signature.signature_url"
                                    alt="Firma Sun's Power MX"
                                    class="conformity-signature-img"
                                />
                            </div>
                            <p v-if="conformity.spmx_signature?.signed_at" class="muted">
                                {{ conformity.spmx_signature.signed_at }}
                            </p>
                            <p v-else class="muted">Pendiente de firma</p>
                        </div>
                    </div>

                    <div class="conformity-actions">
                        <el-button
                            v-if="conformity.public_url"
                            type="primary"
                            :plain="!conformity.needs_signature"
                            @click="openConformityFormat()"
                        >
                            <el-icon><Document /></el-icon>
                            {{ conformity.needs_signature ? 'Firmar formato' : 'Ver formato completo' }}
                        </el-button>
                        <el-button v-if="conformity.pdf_url" plain @click="openConformityFormat(conformity.pdf_url)">
                            <el-icon><Download /></el-icon>
                            Descargar PDF
                        </el-button>
                    </div>
                </el-tab-pane>
            </el-tabs>
        </el-card>

        <AbonoDialog
            v-model:visible="abonoVisible"
            :service-id="service.id"
            :service-number="service.service_number"
            :payment-method="service.payment_method"
            :methods="methods"
            :balance="balance"
            :initial-amount="suggestedAmount"
            :installment-number="abonoInstallmentNumber"
            :includes-interest="abonoIncludesInterest"
            @success="onAbonoSuccess"
        />
    </AppLayout>
</template>

<style scoped>
.show-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}

.show-header-left {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.back-link {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    color: #64748b;
    font-size: 13px;
    text-decoration: none;
}

.back-link:hover {
    color: #10b981;
}

.show-title-row {
    display: flex;
    align-items: center;
    gap: 10px;
}

.show-title {
    margin: 0;
    font-size: 22px;
    font-weight: 700;
    color: #0f172a;
}

.balance-alert {
    margin-bottom: 16px;
}

.panel {
    border-radius: 12px;
}

.info-scroll {
    max-width: 100%;
    overflow-x: auto;
    overflow-y: hidden;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: thin;
}

.info-scroll .info-desc {
    min-width: 560px;
}

.info-desc :deep(.el-descriptions__label) {
    font-weight: 600;
}

.contract-link {
    margin-left: 10px;
    color: #0ea5e9;
    font-size: 13px;
}

.monitoring-card {
    margin-top: 22px;
    padding: 16px;
    border: 1px solid #dbeafe;
    border-radius: 12px;
    background: #f8fbff;
}

.monitoring-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 14px;
}

.monitoring-head-left {
    display: flex;
    align-items: center;
    gap: 12px;
}

.monitoring-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #dbeafe;
    color: #1e3a8a;
}

.monitoring-title {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
    color: #0f172a;
}

.monitoring-subtitle {
    margin: 2px 0 0;
    font-size: 13px;
    color: #475569;
}

.monitoring-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    font-weight: 600;
    color: #1e3a8a;
    text-decoration: none;
    padding: 8px 12px;
    border-radius: 8px;
    background: #ffffff;
    border: 1px solid #bfdbfe;
}

.monitoring-link:hover {
    background: #eff6ff;
}

.monitoring-desc :deep(.el-descriptions__label) {
    font-weight: 600;
}

.monitoring-password {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    margin-right: 6px;
    letter-spacing: 0.06em;
}

.monitoring-url {
    color: #1d4ed8;
    font-size: 12px;
    word-break: break-all;
}

.statement-table {
    margin-bottom: 16px;
}

.interest-positive {
    color: #b91c1c;
    font-weight: 600;
}

.statement-totals {
    display: flex;
    flex-direction: column;
    gap: 6px;
    max-width: 360px;
    margin-bottom: 16px;
}

.total-item {
    display: flex;
    justify-content: space-between;
}

.total-label {
    color: #64748b;
}

.total-value {
    font-weight: 600;
    color: #0f172a;
}

.balance-value {
    color: #0ea5e9;
}

.interest-total {
    color: #b91c1c;
}

.payments-actions {
    margin-bottom: 18px;
}

.section-title {
    font-size: 15px;
    font-weight: 600;
    color: #0f172a;
    margin: 18px 0 10px;
}

.tab-badge {
    margin-left: 6px;
}

.reject-reason {
    margin: 4px 0 0;
    font-size: 12px;
    color: #dc2626;
    line-height: 1.35;
    white-space: normal;
}

.muted {
    color: #94a3b8;
}

.evidence-list {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.evidence-card {
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 14px;
    background: #f8fafc;
}

.evidence-title {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
    color: #0f172a;
}

.evidence-description {
    margin: 4px 0 0;
    font-size: 13px;
    color: #64748b;
    line-height: 1.4;
}

.evidence-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
    gap: 12px;
    margin-top: 12px;
}

.evidence-item {
    min-width: 0;
}

.evidence-image {
    width: 100%;
    height: 150px;
    border-radius: 8px;
    background: #e2e8f0;
    display: block;
}

.evidence-fallback {
    width: 100%;
    height: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 4px;
    color: #94a3b8;
    font-size: 12px;
}

.evidence-filename {
    margin: 5px 0 0;
    font-size: 11px;
    color: #64748b;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.evidence-file {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    width: 100%;
    height: 150px;
    border-radius: 8px;
    border: 1px solid #dbeafe;
    background: #eff6ff;
    color: #1d4ed8;
    text-decoration: none;
    font-size: 12px;
    padding: 8px;
    text-align: center;
    word-break: break-word;
}

/* --- Formato de conformidad --- */
.conformity-banner {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 16px;
    padding: 16px 18px;
    margin-bottom: 16px;
    border-radius: 14px;
    border: 2px solid #f59e0b;
    background: linear-gradient(135deg, #fffbeb, #fef3c7);
    animation: conformity-pulse 1.8s ease-in-out infinite;
}

@keyframes conformity-pulse {
    0%, 100% {
        box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.35), 0 10px 25px -12px rgba(245, 158, 11, 0.6);
    }
    50% {
        box-shadow: 0 0 0 9px rgba(245, 158, 11, 0), 0 10px 25px -6px rgba(245, 158, 11, 0.85);
    }
}

.conformity-banner-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f59e0b;
    color: #ffffff;
    flex-shrink: 0;
}

.conformity-banner-body {
    flex: 1 1 240px;
    min-width: 0;
}

.conformity-banner-body h3 {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: #92400e;
}

.conformity-banner-body p {
    margin: 4px 0 0;
    font-size: 13px;
    color: #b45309;
    line-height: 1.4;
}

.conformity-banner-btn {
    flex-shrink: 0;
    font-weight: 700;
}

.conformity-tab-dot {
    display: inline-block;
    width: 9px;
    height: 9px;
    margin-left: 6px;
    border-radius: 50%;
    background: #f59e0b;
    box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.7);
    animation: conformity-dot 1.4s ease-out infinite;
}

@keyframes conformity-dot {
    0% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.7); }
    70% { box-shadow: 0 0 0 7px rgba(245, 158, 11, 0); }
    100% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0); }
}

.conformity-cta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 16px;
    padding: 18px;
    border-radius: 14px;
    border: 2px dashed #f59e0b;
    background: #fffbeb;
    margin-bottom: 18px;
    animation: conformity-pulse 1.8s ease-in-out infinite;
}

.conformity-cta-icon {
    width: 52px;
    height: 52px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f59e0b;
    color: #ffffff;
    flex-shrink: 0;
}

.conformity-cta-text {
    flex: 1 1 260px;
    min-width: 0;
}

.conformity-cta-text h3 {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: #92400e;
}

.conformity-cta-text p {
    margin: 4px 0 0;
    font-size: 13px;
    color: #b45309;
    line-height: 1.45;
}

.conformity-cta-btn {
    flex-shrink: 0;
    font-weight: 700;
}

.conformity-status {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 14px;
    border-radius: 12px;
    margin-bottom: 16px;
}

.conformity-status strong {
    display: block;
    font-size: 14px;
}

.conformity-status p {
    margin: 3px 0 0;
    font-size: 13px;
    line-height: 1.4;
}

.conformity-status-signed {
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    color: #166534;
}

.conformity-status-pending {
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    color: #1d4ed8;
}

.conformity-table {
    margin-bottom: 12px;
}

.conformity-sku {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 11px;
    color: #94a3b8;
}

.conformity-totals {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-bottom: 14px;
}

.conformity-totals-label {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #64748b;
}

.conformity-observations {
    font-size: 13px;
    color: #334155;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 10px 12px;
    margin-bottom: 16px;
}

.conformity-signatures {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 14px;
    margin-bottom: 18px;
}

.conformity-signature-card {
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 14px;
    background: #ffffff;
    text-align: center;
    font-size: 13px;
    color: #334155;
}

.conformity-signature-card p {
    margin: 4px 0 0;
}

.conformity-signature-role {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #64748b;
    margin-bottom: 8px;
}

.conformity-signature-img-wrap {
    margin-top: 10px;
}

.conformity-signature-img {
    max-height: 70px;
    max-width: 100%;
    object-fit: contain;
}

.conformity-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}
</style>
