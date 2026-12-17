<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import { useConfirm } from 'primevue/useconfirm';
import DateText from '@/Components/DateText.vue';
import { postPanel } from '@/utils/http';
import { tanggal } from '@/utils/format';

const props = defineProps({
    nasabah: { type: Object, required: true },
    status: { type: Object, required: true },
});

const STATUS = {
    belum: ['Belum ada kode', 'secondary'],
    berlaku: ['Kode berlaku', 'success'],
    dipakai: ['Kode sudah dipakai', 'info'],
    kedaluwarsa: ['Kode kedaluwarsa', 'warn'],
};

const confirm = useConfirm();
const memuat = ref(false);
const galat = ref(null);
// Kode hanya dipegang komponen ini, dan dibuang begitu dialog ditutup.
const hasil = ref(null);
const tampil = computed({ get: () => hasil.value !== null, set: (v) => !v && buang() });

function buang() {
    if (hasil.value) URL.revokeObjectURL(hasil.value.slip);
    hasil.value = null;
}

onBeforeUnmount(buang);

function klik() {
    if (props.status.status !== 'berlaku') return terbitkan(false);

    confirm.require({
        header: 'Ganti kode aktivasi',
        message: `Kode ${props.nasabah.nama} masih berlaku sampai ${tanggal(props.status.berlaku_sampai)}. Menerbitkan kode baru membuat kode lama langsung hangus. Lanjutkan?`,
        icon: 'pi pi-exclamation-triangle',
        rejectProps: { label: 'Batal', severity: 'secondary', text: true },
        acceptProps: { label: 'Ya, terbitkan baru', severity: 'warn' },
        accept: () => terbitkan(true),
    });
}

async function terbitkan(ganti) {
    memuat.value = true;
    galat.value = null;

    try {
        const data = await (await postPanel(`/nasabah/${props.nasabah.id}/kode-aktivasi`, { ganti })).json();
        const pdf = Uint8Array.from(atob(data.slip_pdf), (c) => c.charCodeAt(0));
        hasil.value = {
            kode: data.kode,
            berlaku_sampai: data.berlaku_sampai,
            slip: URL.createObjectURL(new Blob([pdf], { type: 'application/pdf' })),
        };
    } catch (error) {
        galat.value = error.message;
    } finally {
        memuat.value = false;
        router.reload({ only: ['kodeAktivasi', 'akunIb', 'item'] });
    }
}
</script>

<template>
    <div class="mt-4 border-t border-surface-200 pt-4 dark:border-surface-700">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                <span class="font-medium">Kode aktivasi</span>
                <Tag :value="STATUS[status.status][0]" :severity="STATUS[status.status][1]" />
                <span v-if="status.status === 'berlaku'" class="text-muted-color">
                    sampai <DateText :value="status.berlaku_sampai" />
                </span>
                <span v-else-if="status.status === 'dipakai'" class="text-muted-color">
                    <DateText :value="status.dipakai_at" jam />
                </span>
                <span v-else-if="status.status === 'kedaluwarsa'" class="text-muted-color">
                    sejak <DateText :value="status.berlaku_sampai" />
                </span>
                <span v-if="status.petugas" class="text-muted-color">· diterbitkan {{ status.petugas }}</span>
            </div>
            <Button
                :label="status.status === 'berlaku' ? 'Terbitkan kode baru' : 'Terbitkan kode aktivasi'"
                icon="pi pi-key"
                :severity="status.status === 'berlaku' ? 'secondary' : 'primary'"
                outlined
                :loading="memuat"
                @click="klik"
            />
        </div>
        <Message v-if="galat" severity="error" class="mt-3" :closable="false">{{ galat }}</Message>

        <Dialog v-model:visible="tampil" modal header="Kode aktivasi" class="w-full max-w-md">
            <div v-if="hasil" class="flex flex-col gap-4">
                <p>
                    Untuk <strong>{{ nasabah.nama }}</strong
                    >, berlaku sampai <DateText :value="hasil.berlaku_sampai" />, sekali pakai.
                </p>
                <p
                    class="rounded-md bg-surface-100 py-4 text-center font-mono text-3xl font-bold tracking-wider dark:bg-surface-800"
                    data-testid="kode-aktivasi"
                >
                    {{ hasil.kode }}
                </p>
                <Message severity="warn" :closable="false">
                    Kode hanya tampil sekali. Cetak atau catat sebelum menutup jendela ini.
                </Message>
            </div>
            <template #footer>
                <Button label="Tutup" severity="secondary" text @click="buang" />
                <a v-if="hasil" :href="hasil.slip" target="_blank" rel="noopener">
                    <Button label="Cetak slip" icon="pi pi-print" />
                </a>
            </template>
        </Dialog>
    </div>
</template>
