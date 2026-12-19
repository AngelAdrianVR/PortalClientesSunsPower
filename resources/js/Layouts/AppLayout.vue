<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ElMessage } from 'element-plus';
import { router, usePage } from '@inertiajs/vue3';
import SideNav from '@/Components/SideNav.vue';

defineProps({
    title: { type: String, default: 'Panel general' },
});

const page = usePage();
const portalClient = computed(() => page.props.portalClient);

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) {
            ElMessage.success(flash.success);
        }

        if (flash?.error) {
            ElMessage.error(flash.error);
        }
    },
    { immediate: true, deep: true }
);

const isMobile = ref(false);
const drawerVisible = ref(false);

function checkViewport() {
    isMobile.value = window.innerWidth < 992;
}

onMounted(() => {
    checkViewport();
    window.addEventListener('resize', checkViewport);
});

onBeforeUnmount(() => {
    window.removeEventListener('resize', checkViewport);
});

function logout() {
    router.post(route('logout'));
}

function goProfile() {
    router.visit(route('portal.profile.show'));
}

// --- Aviso de acceso con PIN (solo si el cliente aún no crea su PIN) ---
const pinPromptVisible = ref(false);

function pinPromptKey(clientId) {
    return `portal_pin_prompt_dismissed_${clientId}`;
}

function dismissPinPrompt() {
    pinPromptVisible.value = false;
    const clientId = portalClient.value?.id;
    if (!clientId) return;
    try {
        sessionStorage.setItem(pinPromptKey(clientId), '1');
    } catch (error) {
        // sessionStorage no disponible (modo privado restrictivo).
    }
}

function goCreatePin() {
    dismissPinPrompt();
    goProfile();
}

watch(
    [() => page.url, portalClient],
    ([url, client]) => {
        const isDashboard = (url || '').startsWith('/dashboard');

        if (!isDashboard || !client || client.has_pin) {
            return;
        }

        let dismissed = false;
        try {
            dismissed = sessionStorage.getItem(pinPromptKey(client.id)) === '1';
        } catch (error) {
            dismissed = false;
        }

        if (!dismissed) {
            pinPromptVisible.value = true;
        }
    },
    { immediate: true }
);

watch(
    () => portalClient.value?.has_pin,
    (hasPin) => {
        if (hasPin) {
            pinPromptVisible.value = false;
        }
    }
);

const initials = computed(() => {
    const name = portalClient.value?.name || 'C';

    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');
});
</script>

<template>
    <el-container class="portal-shell">
        <!-- Navegación lateral (componente): logo, marca y menú Dashboard/Servicios -->
        <SideNav :is-mobile="isMobile" v-model:drawer-visible="drawerVisible" />

        <el-container class="portal-content">
            <el-header class="portal-header">
                <div class="portal-header-left">
                    <el-button v-if="isMobile" text class="menu-toggle" @click="drawerVisible = true">
                        <el-icon :size="20"><Menu /></el-icon>
                    </el-button>
                    <h1 class="portal-title">{{ title }}</h1>
                </div>

                <!-- En móvil el acceso al usuario/cierre de sesión vive en el SideNav (pie del drawer) -->
                <el-dropdown v-if="portalClient && !isMobile" trigger="click">
                    <div class="portal-user">
                        <el-avatar :size="34" :src="portalClient.photo_url" class="portal-avatar">{{ initials }}</el-avatar>
                        <span class="portal-user-name">{{ portalClient.name }}</span>
                        <el-icon class="portal-user-caret"><ArrowDown /></el-icon>
                    </div>
                    <template #dropdown>
                        <el-dropdown-menu>
                            <el-dropdown-item disabled>
                                <span class="dropdown-client">Cliente: {{ portalClient.name }}</span>
                            </el-dropdown-item>
                            <el-dropdown-item @click="goProfile">
                                <el-icon><User /></el-icon>
                                Mi perfil
                            </el-dropdown-item>
                            <el-dropdown-item divided @click="logout">
                                <el-icon><SwitchButton /></el-icon>
                                Cerrar sesión
                            </el-dropdown-item>
                        </el-dropdown-menu>
                    </template>
                </el-dropdown>
            </el-header>

            <el-main class="portal-main">
                <slot />
            </el-main>
        </el-container>

        <!-- Aviso de acceso con PIN: aparece al entrar al portal si aún no hay PIN -->
        <el-dialog
            v-model="pinPromptVisible"
            title="Acceso con PIN"
            width="min(430px, 94vw)"
            align-center
            class="pin-prompt-dialog"
        >
            <div class="pin-prompt-body">
                <div class="pin-prompt-icon">
                    <el-icon :size="30"><Key /></el-icon>
                </div>
                <p class="pin-prompt-text">
                    Ahora puedes acceder a tu portal con un <strong>PIN de 4 dígitos</strong>,
                    además de tu nombre, RFC o número de teléfono.
                </p>
                <p class="pin-prompt-sub">
                    Crea tu PIN y agrega tu foto desde la configuración de tu perfil.
                </p>
            </div>
            <template #footer>
                <div class="pin-prompt-actions">
                    <el-button @click="dismissPinPrompt">Más tarde</el-button>
                    <el-button type="primary" @click="goCreatePin">Crear PIN</el-button>
                </div>
            </template>
        </el-dialog>
    </el-container>
</template>

<style scoped>
.portal-shell {
    height: 100vh;
    background: #f5f7fa;
}

.portal-content {
    display: flex;
    flex-direction: column;
    overflow: hidden;
    min-width: 0;
}

.portal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #ffffff;
    border-bottom: 1px solid #e4e7ed;
    height: 64px;
    padding: 0 24px;
}

.portal-header-left {
    display: flex;
    align-items: center;
    gap: 12px;
}

.portal-title {
    font-size: 18px;
    font-weight: 700;
    color: #1e3a8a;
    margin: 0;
}

.portal-user {
    display: flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
}

.portal-avatar {
    background: #1e3a8a;
    color: #fff;
    font-weight: 600;
}

.portal-user-name {
    font-size: 14px;
    color: #334155;
    max-width: 180px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.portal-user-caret {
    color: #94a3b8;
}

.portal-main {
    overflow-y: auto;
    padding: 24px;
}

.dropdown-client {
    color: #64748b;
    font-size: 12px;
}

.pin-prompt-body {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 12px;
    padding: 4px 6px 0;
}

.pin-prompt-icon {
    width: 64px;
    height: 64px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #eef2ff;
    color: #1e3a8a;
}

.pin-prompt-text {
    margin: 0;
    color: #334155;
    font-size: 14px;
    line-height: 1.6;
}

.pin-prompt-sub {
    margin: 0;
    color: #64748b;
    font-size: 13px;
    line-height: 1.5;
}

.pin-prompt-actions {
    display: flex;
    justify-content: center;
    gap: 10px;
}
</style>
