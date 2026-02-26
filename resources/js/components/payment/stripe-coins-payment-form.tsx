import { useState, useEffect } from 'react';
import { loadStripe } from '@stripe/stripe-js';
import { Elements, CardElement, useStripe, useElements } from '@stripe/react-stripe-js';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from 'react-i18next';
import { Loader2, X } from 'lucide-react';
import { toast } from '@/components/custom-toast';
import { router } from '@inertiajs/react';

interface StripeCoinsPaymentFormProps {
  storeId: number;
  coinsAmount: number;
  amount: number; // المبلغ بالعملة
  currency: string;
  stripeKey: string;
  onSuccess: () => void;
  onCancel: () => void;
}

const CheckoutForm = ({ 
  storeId, 
  coinsAmount, 
  amount, 
  currency, 
  onSuccess, 
  onCancel 
}: Omit<StripeCoinsPaymentFormProps, 'stripeKey'>) => {
  const { t } = useTranslation();
  const stripe = useStripe();
  const elements = useElements();
  const [cardholderName, setCardholderName] = useState('');
  const [processing, setProcessing] = useState(false);

  const handleSubmit = async (event: React.FormEvent) => {
    event.preventDefault();

    if (!stripe || !elements || !cardholderName.trim()) {
      toast.error('الرجاء إدخال جميع الحقول المطلوبة');
      return;
    }

    const cardElement = elements.getElement(CardElement);
    if (!cardElement) return;

    setProcessing(true);

    try {
      const { error, paymentMethod } = await stripe.createPaymentMethod({
        type: 'card',
        card: cardElement,
        billing_details: {
          name: cardholderName,
        },
      });

      if (error) {
        toast.error(error.message || 'فشل الدفع');
        setProcessing(false);
        return;
      }

      // إرسال payment_method_id إلى Backend
      router.post(route('coins.purchase.store'), {
        store_id: storeId,
        amount: coinsAmount,
        payment_method: 'stripe',
        payment_method_id: paymentMethod.id,
        cardholder_name: cardholderName,
      }, {
        preserveScroll: true,
        onSuccess: () => {
          toast.success(`تم شراء ${coinsAmount} كوينز بنجاح!`);
          onSuccess();
        },
        onError: (errors) => {
          const errorMessage = errors.error || Object.values(errors).join(', ') || 'فشل في شراء الكوينز';
          toast.error(errorMessage);
        },
        onFinish: () => {
          setProcessing(false);
        }
      });
    } catch (err: any) {
      toast.error(err.message || 'حدث خطأ أثناء معالجة الدفع');
      setProcessing(false);
    }
  };

  const cardElementOptions = {
    style: {
      base: {
        fontSize: '16px',
        color: '#424770',
        '::placeholder': {
          color: '#aab7c4',
        },
      },
      invalid: {
        color: '#9e2146',
      },
    },
  };

  return (
    <form onSubmit={handleSubmit} className="space-y-4">
      <div className="space-y-2">
        <Label htmlFor="cardholder-name">اسم حامل البطاقة</Label>
        <Input
          id="cardholder-name"
          type="text"
          value={cardholderName}
          onChange={(e) => setCardholderName(e.target.value)}
          placeholder="أدخل اسم حامل البطاقة"
          required
          disabled={processing}
        />
      </div>

      <div className="space-y-2">
        <Label>تفاصيل البطاقة</Label>
        <div className="p-3 border rounded-md bg-white">
          <CardElement options={cardElementOptions} />
        </div>
      </div>

      <div className="bg-blue-50 border border-blue-200 rounded-lg p-4">
        <div className="flex items-center justify-between text-sm">
          <span className="text-muted-foreground">المبلغ المطلوب:</span>
          <span className="font-semibold">{amount.toFixed(2)} {currency.toUpperCase()}</span>
        </div>
        <div className="flex items-center justify-between text-sm mt-1">
          <span className="text-muted-foreground">عدد الكوينز:</span>
          <span className="font-semibold">{coinsAmount.toLocaleString()} كوينز</span>
        </div>
      </div>

      <div className="flex gap-3 pt-4">
        <Button
          type="button"
          variant="outline"
          onClick={onCancel}
          disabled={processing}
          className="flex-1"
        >
          <X className="h-4 w-4 mr-2" />
          إلغاء
        </Button>
        <Button
          type="submit"
          disabled={!stripe || processing}
          className="flex-1"
        >
          {processing ? (
            <>
              <Loader2 className="h-4 w-4 mr-2 animate-spin" />
              جاري المعالجة...
            </>
          ) : (
            'دفع الآن'
          )}
        </Button>
      </div>
    </form>
  );
};

export function StripeCoinsPaymentForm({ 
  storeId, 
  coinsAmount, 
  amount, 
  currency, 
  stripeKey, 
  onSuccess, 
  onCancel 
}: StripeCoinsPaymentFormProps) {
  const { t } = useTranslation();
  const [stripePromise, setStripePromise] = useState<any>(null);

  useEffect(() => {
    if (stripeKey && stripeKey.startsWith('pk_')) {
      setStripePromise(loadStripe(stripeKey));
    }
  }, [stripeKey]);

  if (!stripeKey || !stripeKey.startsWith('pk_')) {
    return (
      <div className="p-4 text-center text-red-500 border border-red-200 rounded-lg bg-red-50">
        Stripe غير مُكوَّن بشكل صحيح
      </div>
    );
  }

  if (!stripePromise) {
    return (
      <div className="p-4 text-center">
        <Loader2 className="h-6 w-6 animate-spin mx-auto mb-2" />
        <p className="text-sm text-muted-foreground">جاري تحميل Stripe...</p>
      </div>
    );
  }

  return (
    <Elements stripe={stripePromise}>
      <CheckoutForm
        storeId={storeId}
        coinsAmount={coinsAmount}
        amount={amount}
        currency={currency}
        onSuccess={onSuccess}
        onCancel={onCancel}
      />
    </Elements>
  );
}
