import * as React from 'react';
import { cn } from '@/lib/utils';

function Table({ className, ...props }: React.ComponentProps<'table'>) {
    return (
        <div className="overflow-x-auto rounded-xl border">
            <table className={cn('w-full text-sm', className)} {...props} />
        </div>
    );
}

function TableHeader({ className, ...props }: React.ComponentProps<'thead'>) {
    return (
        <thead
            className={cn('bg-muted/50 text-left text-muted-foreground', className)}
            {...props}
        />
    );
}

function TableRow({ className, ...props }: React.ComponentProps<'tr'>) {
    return <tr className={cn('border-t first:border-t-0', className)} {...props} />;
}

function TableHead({ className, ...props }: React.ComponentProps<'th'>) {
    return <th className={cn('px-4 py-2 font-medium', className)} {...props} />;
}

function TableCell({ className, ...props }: React.ComponentProps<'td'>) {
    return <td className={cn('px-4 py-2 align-top', className)} {...props} />;
}

function TableEmpty({ colSpan, children }: { colSpan: number; children: React.ReactNode }) {
    return (
        <tr>
            <td colSpan={colSpan} className="px-4 py-8 text-center text-muted-foreground">
                {children}
            </td>
        </tr>
    );
}

export { Table, TableHeader, TableRow, TableHead, TableCell, TableEmpty };
