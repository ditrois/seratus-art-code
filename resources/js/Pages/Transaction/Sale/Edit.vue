<script setup>
import InputError from "@/Components/InputError.vue";
import InputLabel from "@/Components/InputLabel.vue";
import Modal from "@/Components/Modal.vue";
import PrimaryButton from "@/Components/PrimaryButton.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import SelectInput from "@/Components/SelectInput.vue";
import TextInput from "@/Components/TextInput.vue";
import { useForm } from "@inertiajs/vue3";
import { watchEffect, ref, nextTick } from "vue";

const props = defineProps({
    show: Boolean,
    title: String,
    transaction: Object,
    sale: Object,
});

const isShowNonMPFields = ref(false)
const isDP = ref(false)
const amountInput = ref(null); 

if(props.transaction.source == 'shopee' || props.transaction.source == 'tokped' || props.transaction.source == 'etsy' || props.transaction.source == 'amazon' || props.transaction.source == 'ebay' || props.transaction.source == 'website'){
    isShowNonMPFields.value = false;
}else{
    isShowNonMPFields.value = true;
}

const emit = defineEmits(["close"]);

const form = useForm({
    payment_channel: '',
    payment_type: '',
    proof_of_payment: '',
    amount: '',
    price: '',
    description: '',
    date: new Date().toISOString().substr(0, 10),
    transaction_id: props.transaction.id,
});

const update = () => {
    if (isNaN(Number(form.amount))) {
        form.amount = "";
    }
    if (isNaN(Number(form.price))) {
        form.price = "";
    }

    form.amount = unformatNumber(amountDisplay.value);
    form.price = unformatNumber(priceDisplay.value);
    form.put(route("sale.update", props.sale?.id), {
        preserveScroll: true,
        onSuccess: () => {
            emit("close");
            form.reset();
        },
        onError: () => null,
        onFinish: () => null,
    });
};

const onChange = (event) => {
    if(event.target.value == 'dp'){
        isDP.value = true;
    }else{
        isDP.value = false;
    }
};

watchEffect(() => {
    if (props.show) {
        nextTick(() => {
            if (amountInput.value) {
                amountInput.value.$el.focus();
            }
        });

        var date = new Date(props.sale?.date);
        date.setHours(date.getHours() + 8);

        form.errors = {};
        form.payment_channel = props.sale?.payment_channel;
        form.payment_type = props.sale?.payment_type;
        form.proof_of_payment = props.sale?.proof_of_payment;
        form.amount = props.sale?.amount;
        form.price = props.sale?.price;
        form.description = props.sale?.description;
        form.date = date.toISOString().slice(0,10);
        form.errors = {};
    }
});

const payment_channels = [
    {
        value : 'bca',
        label: 'BCA'
    },
    {
        value : 'mandiri',
        label: 'Mandiri'
    },
    {
        value : 'bni',
        label: 'BNI'
    },
    {
        value : 'jenius',
        label: 'Jenius'
    }
]

const payment_types = [
    {
        value : 'full_payment',
        label: 'Full Payment'
    },
    {
        value : 'dp',
        label: 'DP'
    },
    {
        value : 'pelunasan',
        label: 'Pelunasan'
    }
]

const formatNumber = (value) => {
    if (!value) return "";
    return value.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
};

const unformatNumber = (value) => {
    if (!value) return "";
    return value.replace(/\./g, '').replace(/,/g, '');
};

const amountDisplay = ref("");
const priceDisplay = ref("");

const handleInput = (event) => {
    let input = event.target.value;
    input = input.replace(/[^\d,\.]/g, '');
    form.amount = unformatNumber(input);
    amountDisplay.value = formatNumber(form.amount);
};

const handlePriceInput = (event) => {
    let input = event.target.value;
    input = input.replace(/[^\d,\.]/g, '');
    form.price = unformatNumber(input);
    priceDisplay.value = formatNumber(form.price);
};

watchEffect(() => {
    amountDisplay.value = formatNumber(form.amount);
    priceDisplay.value = formatNumber(form.price);
});
</script>

<template>
    <section class="space-y-6">
        <Modal :show="props.show" @close="emit('close')">
            <form class="p-6" @submit.prevent="update">
                <h2
                    class="text-lg font-medium text-slate-900 dark:text-slate-100"
                >
                    {{ lang().label.edit }} {{ props.title }}
                </h2>
                <div class="my-6 space-y-4">                    
                    <div v-if="isShowNonMPFields">
                        <InputLabel for="payment_channel" value="Payment Channel" />
                        <SelectInput
                            id="payment_channel"
                            class="mt-1 block w-full"
                            v-model="form.payment_channel"
                            required
                            :dataSet="payment_channels"
                        >
                        </SelectInput>
                        <InputError class="mt-2" :message="form.errors.payment_channel" />
                    </div>
                    
                    <div v-if="isShowNonMPFields">
                        <InputLabel for="payment_type" value="Payment Type" />
                        <SelectInput
                            id="payment_type"
                            class="mt-1 block w-full"
                            v-model="form.payment_type"
                            required
                            :dataSet="payment_types"
                            @change="onChange($event)"
                        >
                        </SelectInput>
                        <InputError class="mt-2" :message="form.errors.payment_type" />
                    </div>

                    <div>
                        <InputLabel for="amount" value="Amount" />
                        <div class="relative mt-1">
                            <TextInput
                                id="amount"
                                type="text"
                                class="mt-1 block w-full pl-8 pr-2"
                                v-model="amountDisplay"
                                @input="handleInput"
                                placeholder="ex: 100,000"
                                :error="form.errors.amount"
                                ref="amountInput"
                            />
                            <InputError class="mt-2" :message="form.errors.amount" />
                            <span class="absolute left-2 top-1/2 transform -translate-y-1/2 text-gray-700 dark:text-gray-300">
                                Rp
                            </span>
                        </div>
                    </div>

                    <div v-if="isShowNonMPFields && isDP">
                        <InputLabel for="price" value="Full Price" />
                        <TextInput
                            id="price"
                            type="text"
                            class="mt-1 block w-full"
                            v-model="priceDisplay"
                            @input="handlePriceInput"
                            placeholder="ex: 200,000"
                            :error="form.errors.price"
                        />
                        <InputError class="mt-2" :message="form.errors.price" />
                    </div>

                    <div>
                        <InputLabel for="description" value="Deskripsi" />
                        <TextInput
                            id="description"
                            type="text"
                            class="mt-1 block w-full"
                            v-model="form.description"
                            placeholder="ex: Pandil Rama Sita 50 cm"
                            :error="form.errors.description"
                        />
                        <InputError class="mt-2" :message="form.errors.description" />
                    </div>

                    <div>
                        <InputLabel for="date" value="Tanggal" />
                        <TextInput
                            id="date"
                            type="date"
                            class="mt-1 block w-full"
                            v-model="form.date"
                            :error="form.errors.date"
                        />
                        <InputError class="mt-2" :message="form.errors.date" />
                    </div>
                </div>
                <div class="flex justify-end">
                    <SecondaryButton
                        :disabled="form.processing"
                        @click="emit('close')"
                    >
                        {{ lang().button.close }}
                    </SecondaryButton>
                    <PrimaryButton v-if="$page.props.auth.can['write-finance']"
                        class="ml-3"
                        :class="{ 'opacity-25': form.processing }"
                        :disabled="form.processing"
                        @click="update"
                    >
                        {{
                            form.processing
                                ? lang().button.save + "..."
                                : lang().button.save
                        }}
                    </PrimaryButton>
                </div>
            </form>
        </Modal>
    </section>
</template>
