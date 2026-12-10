import { formatCents } from '@/lib/estimate-form';

type ActivityBalance = {
    allocation_cents: string | null;
    expenditure_cents: string;
    held_cents: string;
    available_cents: string | null;
};

type Props = {
    balance: ActivityBalance;
    estimateTotalCents: bigint;
};

export default function ActivityBalancePanel({
    balance,
    estimateTotalCents,
}: Props) {
    if (
        balance.allocation_cents === null
        || balance.available_cents === null
    ) {
        return (
            <div
                className="rounded border border-red-300 p-3 text-red-700"
                role="status"
            >
                No allocation has been entered for this activity and office.
                An estimate cannot be saved until an allocation is available.
            </div>
        );
    }

    const available = BigInt(balance.available_cents);

    return (
        <section
            className="space-y-2 rounded border border-border bg-muted/30 p-3"
            aria-label="Activity balance"
        >
            <h2 className="font-semibold">Activity balance</h2>

            <div className="grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <p>
                    Allocation:{' '}
                    <strong>
                        Rs. {formatCents(BigInt(balance.allocation_cents))}
                    </strong>
                </p>

                <p>
                    Actual expenditure:{' '}
                    <strong>
                        Rs. {formatCents(BigInt(balance.expenditure_cents))}
                    </strong>
                </p>

                <p>
                    Approved estimates on hold:{' '}
                    <strong>
                        Rs. {formatCents(BigInt(balance.held_cents))}
                    </strong>
                </p>

                <p>
                    Available for an estimate:{' '}
                    <strong>
                        Rs. {formatCents(available)}
                    </strong>
                </p>
            </div>

            <p className="text-sm text-muted-foreground">
                Available balance is the allocation less recorded actual
                expenditure and approved estimates on hold.
            </p>

            {estimateTotalCents > available && (
                <p
                    role="alert"
                    className="font-medium text-red-700"
                >
                    The estimate total exceeds the available activity balance.
                    Reduce the estimate amount before saving.
                </p>
            )}
        </section>
    );
}