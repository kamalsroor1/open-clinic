export type User = {
    id: number;
    name: string;
    email: string;
    role: 'owner' | 'branch_manager' | 'doctor' | 'receptionist' | 'accountant';
    role_label: string;
    branch: string | null;
};

export type Abilities = {
    patients: boolean;
    book: boolean;
    invoices: boolean;
    today: boolean;
    money: boolean;
};

export type Auth = {
    user: User;
    can: Abilities;
};
