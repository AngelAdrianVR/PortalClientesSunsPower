<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AuthenticationCard from '@/Components/AuthenticationCard.vue';
import AuthenticationCardLogo from '@/Components/AuthenticationCardLogo.vue';

defineProps({
    status: String,
});

const activeTab = ref('identity');

const form = useForm({
    // Identificador: correo, RFC, nombre completo o teléfono del cliente.
    email: '',
});

const pinForm = useForm({
    pin: '',
});

const submit = () => {
    form.post(route('login'));
};

const submitPin = () => {
    pinForm.post(route('login.pin'));
};

const onPinInput = (value) => {
    pinForm.pin = String(value || '').replace(/\D/g, '').slice(0, 4);
};
</script>

<template>
    <Head title="Iniciar sesión" />

    <AuthenticationCard>
       <template #logo>
            <AuthenticationCardLogo class="w-20 h-20" />
        </template>

        <div class="text-center mb-5">
            <h2 class="text-2xl font-bold text-gray-800">Portal de Clientes</h2>
            <p class="text-sm text-gray-500 mt-1 leading-relaxed">
                Ingresa con tu nombre, RFC, teléfono, correo o con tu PIN de 4 dígitos.
            </p>
        </div>

        <el-alert v-if="status" type="success" :closable="false" show-icon class="mb-5">
            {{ status }}
        </el-alert>

        <el-tabs v-model="activeTab" class="login-tabs">
            <el-tab-pane label="Con mis datos" name="identity">
                <form @submit.prevent="submit" class="pt-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5" for="email">
                        Correo, RFC, nombre completo o teléfono
                    </label>

                    <el-input
                        id="email"
                        v-model="form.email"
                        size="large"
                        placeholder="ej. Juan Robles, RFC o 5512345678"
                        autofocus
                        autocomplete="username"
                        class="w-full"
                    >
                        <template #prefix>
                            <el-icon><User /></el-icon>
                        </template>
                    </el-input>

                    <p v-if="form.errors.email" class="mt-1.5 text-sm text-red-600">
                        {{ form.errors.email }}
                    </p>

                    <el-button
                        type="primary"
                        size="large"
                        native-type="submit"
                        class="w-full mt-6 !text-base font-semibold"
                        :loading="form.processing"
                        :disabled="form.processing"
                    >
                        Entrar al portal
                    </el-button>
                </form>
            </el-tab-pane>

            <el-tab-pane label="Con mi PIN" name="pin">
                <form @submit.prevent="submitPin" class="pt-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5" for="pin">
                        PIN de 4 dígitos
                    </label>

                    <el-input
                        id="pin"
                        :model-value="pinForm.pin"
                        size="large"
                        placeholder="••••"
                        maxlength="4"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        class="w-full pin-input"
                        @input="onPinInput"
                    />

                    <p v-if="pinForm.errors.pin" class="mt-1.5 text-sm text-red-600">
                        {{ pinForm.errors.pin }}
                    </p>

                    <el-button
                        type="primary"
                        size="large"
                        native-type="submit"
                        class="w-full mt-6 !text-base font-semibold"
                        :loading="pinForm.processing"
                        :disabled="pinForm.processing"
                    >
                        Entrar con PIN
                    </el-button>

                    <p class="mt-4 text-xs text-gray-500 text-center leading-relaxed">
                        ¿Aún no tienes PIN? Ingresa con tus datos y créalo desde tu perfil.
                    </p>
                </form>
            </el-tab-pane>
        </el-tabs>

        <div class="mt-6 pt-5 border-t border-gray-100 text-center">
            <p class="text-xs text-gray-400 leading-relaxed">
                Acceso exclusivo para clientes registrados de Sun's Power MX.
                Si no puedes ingresar, contacta a la empresa.
            </p>
        </div>
    </AuthenticationCard>
</template>

<style scoped>
.login-tabs :deep(.el-tabs__header) {
    margin-bottom: 10px;
}

.login-tabs :deep(.el-tabs__nav) {
    width: 100%;
    display: flex;
}

.login-tabs :deep(.el-tabs__item) {
    flex: 1;
    justify-content: center;
    font-weight: 600;
}

.pin-input :deep(.el-input__inner) {
    letter-spacing: 0.5em;
    font-size: 20px;
    font-weight: 700;
    text-align: center;
}
</style>
