<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    client: { type: Object, required: true },
});

const photoForm = useForm({ photo: null });
const pinForm = useForm({ pin: '' });

const photoPreview = ref(null);
const fileInput = ref(null);

const avatarSrc = computed(() => photoPreview.value || props.client.photo_url || null);

const initials = computed(() => {
    const name = props.client.name || 'C';

    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');
});

function revokePreview() {
    if (photoPreview.value) {
        URL.revokeObjectURL(photoPreview.value);
        photoPreview.value = null;
    }
}

function pickPhoto() {
    fileInput.value?.click();
}

function onPhotoChange(event) {
    const file = event.target.files?.[0] || null;

    revokePreview();

    if (file) {
        photoPreview.value = URL.createObjectURL(file);
    }

    photoForm.photo = file;
}

function submitPhoto() {
    if (!photoForm.photo) {
        return;
    }

    photoForm.post(route('portal.profile.photo'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            photoForm.reset();
            revokePreview();
            if (fileInput.value) {
                fileInput.value.value = '';
            }
        },
    });
}

function onPinInput(value) {
    pinForm.pin = String(value || '').replace(/\D/g, '').slice(0, 4);
}

function submitPin() {
    pinForm.post(route('portal.profile.pin'), {
        preserveScroll: true,
        onSuccess: () => {
            pinForm.reset();
        },
    });
}

onBeforeUnmount(revokePreview);
</script>

<template>
    <Head title="Mi perfil" />

    <AppLayout title="Mi perfil">
        <div class="profile-grid">
            <!-- Datos personales y foto -->
            <el-card shadow="never" class="profile-card">
                <template #header>
                    <div class="card-head">
                        <div>
                            <h3 class="card-title">Mi información</h3>
                            <p class="card-subtitle">Datos con los que estás registrado como cliente.</p>
                        </div>
                    </div>
                </template>

                <div class="photo-block">
                    <el-avatar :size="112" :src="avatarSrc" class="profile-avatar">{{ initials }}</el-avatar>

                    <div class="photo-actions">
                        <input
                            ref="fileInput"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="hidden-input"
                            @change="onPhotoChange"
                        />
                        <div class="photo-buttons">
                            <el-button type="primary" plain @click="pickPhoto">
                                <el-icon><Camera /></el-icon>
                                <span class="ml-2">Cambiar foto</span>
                            </el-button>
                            <el-button
                                v-if="photoForm.photo"
                                type="primary"
                                :loading="photoForm.processing"
                                @click="submitPhoto"
                            >
                                Guardar foto
                            </el-button>
                        </div>
                        <p class="photo-hint">JPG, PNG o WEBP. Máximo 4 MB.</p>
                        <p v-if="photoForm.errors.photo" class="form-error">{{ photoForm.errors.photo }}</p>
                    </div>
                </div>

                <el-descriptions :column="1" border class="profile-info">
                    <el-descriptions-item label="Nombre">{{ client.name || '—' }}</el-descriptions-item>
                    <el-descriptions-item label="RFC">{{ client.tax_id || '—' }}</el-descriptions-item>
                    <el-descriptions-item label="Teléfono">{{ client.phone || '—' }}</el-descriptions-item>
                    <el-descriptions-item v-if="client.email" label="Correo">{{ client.email }}</el-descriptions-item>
                    <el-descriptions-item v-if="client.contact_person" label="Contacto">
                        {{ client.contact_person }}
                    </el-descriptions-item>
                </el-descriptions>
            </el-card>

            <!-- PIN de acceso -->
            <el-card shadow="never" class="profile-card">
                <template #header>
                    <div class="card-head">
                        <div>
                            <h3 class="card-title">PIN de acceso</h3>
                            <p class="card-subtitle">Entra al portal con un PIN de 4 dígitos.</p>
                        </div>
                        <el-tag :type="client.has_pin ? 'success' : 'info'" size="small" round>
                            {{ client.has_pin ? 'PIN activo' : 'Sin PIN' }}
                        </el-tag>
                    </div>
                </template>

                <el-alert type="info" :closable="false" show-icon class="pin-alert">
                    <template #title>Acceso rápido con PIN</template>
                    <span>
                        Tu PIN debe ser de 4 dígitos y no puede repetirse con otro cliente. Puedes cambiarlo en
                        cualquier momento.
                        <template v-if="client.has_pin">
                            Ya puedes iniciar sesión con tu PIN, además de tu nombre, RFC, teléfono o correo.
                        </template>
                    </span>
                </el-alert>

                <form class="pin-form" @submit.prevent="submitPin">
                    <label class="field-label" for="portal-pin">
                        {{ client.has_pin ? 'Nuevo PIN' : 'Crear PIN' }}
                    </label>
                    <el-input
                        id="portal-pin"
                        :model-value="pinForm.pin"
                        size="large"
                        placeholder="4 dígitos"
                        maxlength="4"
                        inputmode="numeric"
                        autocomplete="off"
                        class="pin-field"
                        @input="onPinInput"
                    />
                    <p v-if="pinForm.errors.pin" class="form-error">{{ pinForm.errors.pin }}</p>

                    <el-button
                        type="primary"
                        size="large"
                        native-type="submit"
                        :loading="pinForm.processing"
                        :disabled="pinForm.processing || pinForm.pin.length !== 4"
                        class="pin-submit"
                    >
                        {{ client.has_pin ? 'Cambiar PIN' : 'Crear PIN' }}
                    </el-button>
                </form>
            </el-card>
        </div>
    </AppLayout>
</template>

<style scoped>
.profile-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
    gap: 20px;
    align-items: start;
}

@media (max-width: 991px) {
    .profile-grid {
        grid-template-columns: 1fr;
    }
}

.profile-card {
    border-radius: 14px;
    border: 1px solid #e4e7ed;
}

.card-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
}

.card-title {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: #1e3a8a;
}

.card-subtitle {
    margin: 4px 0 0;
    font-size: 12px;
    color: #64748b;
}

.photo-block {
    display: flex;
    align-items: flex-start;
    gap: 20px;
    margin-bottom: 22px;
    flex-wrap: wrap;
}

.profile-avatar {
    flex-shrink: 0;
    background: #1e3a8a;
    color: #fff;
    font-size: 32px;
    font-weight: 700;
}

.photo-actions {
    flex: 1;
    min-width: 190px;
}

.photo-buttons {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.photo-hint {
    margin: 8px 0 0;
    font-size: 12px;
    color: #94a3b8;
}

.hidden-input {
    display: none;
}

.form-error {
    margin: 8px 0 0;
    font-size: 13px;
    color: #dc2626;
}

.profile-info {
    width: 100%;
}

.pin-alert {
    margin-bottom: 18px;
}

.pin-form {
    display: flex;
    flex-direction: column;
}

.field-label {
    display: block;
    margin-bottom: 8px;
    font-size: 13px;
    font-weight: 600;
    color: #334155;
}

.pin-field :deep(.el-input__inner) {
    letter-spacing: 0.4em;
    font-size: 18px;
    font-weight: 700;
}

.pin-submit {
    margin-top: 16px;
    width: 100%;
}
</style>
