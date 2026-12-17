<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Message from 'primevue/message';
import RadioButton from 'primevue/radiobutton';
import { useConfirm } from 'primevue/useconfirm';
import PageHeader from '@/Components/PageHeader.vue';
import { postPanel } from '@/utils/http';

const props = defineProps({
    kelas: { type: Array, default: () => [] },
    hariBerlaku: { type: Number, required: true },
    maksimal: { type: Number, required: true },
    kodeWajib: { type: Boolean, default: false },
});

const confirm = useConfirm();
const dipilih = ref([]);
const ganti = ref(false);
const memuat = ref(false);
const galat = ref(null);
// PDF hanya dipegang halaman ini dan hilang saat halaman ditinggalkan.
const hasil = ref(null);

const total = (kolom) => dipilih.value.reduce((jumlah, k) => jumlah + k[kolom], 0);
const berlaku = computed(() => total('kode_berlaku'));
const akanTerbit = computed(() => total('belum_aktivasi') - (ganti.value ? 0 : berlaku.value));
const terlaluBanyak = computed(() => akanTerbit.value > props.maksimal);

function buang() {
    if (hasil.value) URL.revokeObjectURL(hasil.value.url);
    hasil.value = null;
}

onBeforeUnmount(buang);

function klik() {
    const hangus = ganti.value && berlaku.value > 0;

    confirm.require({
        header: 'Terbitkan kode aktivasi',
        message:
            `${akanTerbit.value} kode akan diterbitkan untuk ${dipilih.value.length} kelas.` +
            (hangus
                ? ` PERHATIAN: ${berlaku.value} kode yang sudah dibagikan dan masih berlaku langsung hangus.`
                : '') +
            ' Lanjutkan?',
        icon: hangus ? 'pi pi-exclamation-triangle' : 'pi pi-key',
        rejectProps: { label: 'Batal', severity: 'secondary', text: true },
        acceptProps: { label: 'Ya, terbitkan', severity: hangus ? 'warn' : 'primary' },
        accept: terbitkan,
    });
}

async function terbitkan() {
    memuat.value = true;
    galat.value = null;
    buang();

    try {
        const response = await postPanel('/nasabah/kode-aktivasi', {
            kelas: dipilih.value.map((k) => k.kelas),
            ganti: ganti.value,
        });
        hasil.value = {
            jumlah: response.headers.get('X-Jumlah-Kode'),
            url: URL.createObjectURL(await response.blob()),
        };
        dipilih.value = [];
        ganti.value = false;
    } catch (error) {
        galat.value = error.message;
    } finally {
        memuat.value = false;
        router.reload({ only: ['kelas'] });
    }
}
</script>

<template>
    <Head title="Kode aktivasi" />

    <PageHeader
        title="Kode aktivasi per kelas"
        subtitle="Terbitkan kode aktivasi Internet Banking dan cetak slipnya untuk dibagikan."
    >
        <Link href="/nasabah"><Button label="Nasabah" icon="pi pi-arrow-left" severity="secondary" text /></Link>
    </PageHeader>

    <div class="flex max-w-3xl flex-col gap-5">
        <Message v-if="hasil" severity="success" :closable="false">
            <div class="flex flex-col gap-3">
                <p>
                    <strong>{{ hasil.jumlah }} kode diterbitkan.</strong> Cetak atau unduh sekarang: PDF ini tidak
                    disimpan di server dan hilang begitu halaman ditinggalkan. Slip yang hilang harus diterbitkan ulang.
                </p>
                <div class="flex flex-wrap gap-2">
                    <a :href="hasil.url" target="_blank" rel="noopener">
                        <Button label="Buka dan cetak PDF" icon="pi pi-print" />
                    </a>
                    <a :href="hasil.url" download="kode-aktivasi.pdf">
                        <Button label="Unduh" icon="pi pi-download" severity="secondary" outlined />
                    </a>
                </div>
            </div>
        </Message>
        <Message v-if="galat" severity="error" :closable="false">{{ galat }}</Message>

        <div class="card flex flex-col gap-5">
            <p class="text-sm text-muted-color">
                Kode diterbitkan untuk siswa aktif yang belum punya akun Internet Banking, berlaku {{ hariBerlaku }}
                hari, dan sekali pakai. Guru, karyawan, dan lembaga: terbitkan dari halaman detail nasabah.
                <template v-if="!kodeWajib">
                    Saat ini aktivasi belum mewajibkan kode; kode bisa dibagikan lebih dulu.
                </template>
            </p>

            <DataTable
                v-model:selection="dipilih"
                :value="kelas"
                data-key="kelas"
                size="small"
                scrollable
                scroll-height="26rem"
            >
                <template #empty>Tidak ada siswa yang perlu kode aktivasi.</template>
                <Column selection-mode="multiple" header-style="width: 3rem" />
                <Column field="kelas" header="Kelas" />
                <Column field="belum_aktivasi" header="Belum aktivasi" class="text-right" />
                <Column field="kode_berlaku" header="Kode masih berlaku" class="text-right" />
            </DataTable>

            <fieldset v-if="berlaku" class="flex flex-col gap-2">
                <legend class="mb-2 font-medium">{{ berlaku }} siswa terpilih masih punya kode yang berlaku</legend>
                <div class="flex items-center gap-2">
                    <RadioButton v-model="ganti" input-id="lewati" name="ganti" :value="false" />
                    <label for="lewati">Lewati siswa tersebut</label>
                </div>
                <div class="flex items-center gap-2">
                    <RadioButton v-model="ganti" input-id="ganti" name="ganti" :value="true" />
                    <label for="ganti">Terbitkan kode baru untuk semua; kode lama langsung hangus</label>
                </div>
            </fieldset>

            <div class="flex flex-wrap items-center justify-end gap-3">
                <span v-if="terlaluBanyak" class="text-sm text-red-600">
                    Maksimal {{ maksimal }} kode sekali terbit. Kurangi kelasnya.
                </span>
                <Button
                    :label="dipilih.length ? `Terbitkan ${akanTerbit} kode` : 'Pilih kelas'"
                    icon="pi pi-key"
                    :loading="memuat"
                    :disabled="akanTerbit < 1 || terlaluBanyak"
                    @click="klik"
                />
            </div>
        </div>
    </div>
</template>
