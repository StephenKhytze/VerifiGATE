export type ExemptionTypeOption = {
    id: number;
    name: string;
};

export type DepartmentOption = {
    id: number;
    name: string;
};

export type EventItem = {
    id: number;
    name: string;
    event_type: 'major' | 'department';
    event_type_label: string;
    department_id: number | null;
    department_name: string | null;
    event_date: string;
    event_date_label: string;
    start_time: string | null;
    end_time: string | null;
    requires_ticket: boolean;
    requires_uniform_check: boolean;
    capacity: number | null;
    has_letter: boolean;
    letter_name: string | null;
    letter_url: string | null;
    is_active: boolean;
    is_cancelled: boolean;
    has_scans: boolean;
    paid_count?: number;
    exemption_type_ids: number[];
    exemption_types: ExemptionTypeOption[];
};

export type ArchivedEventItem = EventItem & {
    total_attendees: number;
    departments: Array<{
        department: string;
        attendees: number;
    }>;
};

export type OverlapWarning = {
    has_overlap: boolean;
    overlapping: Array<{
        id: number;
        name: string;
        event_type: 'major' | 'department';
        start_time: string | null;
        end_time: string | null;
        requires_ticket: boolean;
    }>;
    priority_explanation: string | null;
};

export type PaymentRow = {
    student_id: number;
    student_number: string;
    name: string;
    section: string;
    is_paid: boolean;
    marked_by: string | null;
    marked_at: string | null;
};

export type PaymentsPagePayload = {
    rows: PaymentRow[];
    summary: {
        total_students: number;
        paid: number;
        unpaid: number;
    };
    pagination: {
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
    };
};

export type EventsPageProps = {
    today: string;
    events: EventItem[];
    upcomingMajor: EventItem[];
    archive: ArchivedEventItem[];
    exemptionTypes: ExemptionTypeOption[];
    departments: DepartmentOption[];
};

export type AttendanceRow = {
    id: string;
    name: string;
    student_number: string;
    department: string;
    entry_time: string;
    exit_time: string | null;
};

export type AttendanceArchiveItem = {
    id: number;
    name: string;
    event_type_label: string;
    event_date: string;
    event_date_label: string;
    start_time: string | null;
    end_time: string | null;
    is_cancelled: boolean;
    total_attendees: number;
    departments: Array<{
        department: string;
        attendees: number;
    }>;
    attendees: AttendanceRow[];
};

export type EventAttendancePageProps = {
    mode: 'ongoing' | 'archive';
    filters: {
        search: string;
        sort_by:
            | 'name'
            | 'student_number'
            | 'department'
            | 'entry_time'
            | 'exit_time';
        sort_dir: 'asc' | 'desc';
    };
    ongoingEvent: {
        id: number;
        name: string;
        event_type_label: string;
        event_date_label: string;
        start_time: string | null;
        end_time: string | null;
        total_attendees: number;
    } | null;
    attendees: AttendanceRow[];
    archive: AttendanceArchiveItem[];
};
