import { X } from "lucide-react";
import { useEffect } from "react";

export type LogDetailData = {
    modal_title: string;
    code_label: string;
    time_label: string;
    scan_attempts: number;
    uniform_status: string | null;
    uniform_confidence: number | null;
    exemption_label: string;
    sms_status: string;
    is_flagged: boolean;
    decided_by_label: string;
};

export type SelectedLogModalPayload = {
    name: string;
    code: string;
    group: string;
    detail: LogDetailData;
};

type logDetailModalProps = {
    payload: SelectedLogModalPayload | null;
    onClose: () => void;
};

export default function LogDetailModal({
    payload,
    onClose,
}: logDetailModalProps) {
    useEffect(() => {
        if (!payload) return;
        function handleKeyDown(e: KeyboardEvent) {
            if (e.key === "Escape") {
                onClose();
            }
        }
        window.addEventListener("keydown", handleKeyDown);
        return () => window.removeEventListener("keydown", handleKeyDown);
    }, [payload, onClose]);

    if (!payload) return null;

    const { name, code, group, detail } = payload;
    const isCompliant = detail.uniform_status === "compliant";
    const uniformText = detail.uniform_status
        ? `${isCompliant ? "Compliant" : "Non-compliant"}${
              detail.uniform_confidence !== null
                  ? ` (${detail.uniform_confidence.toFixed(2)}%)`
                  : ""
          }`
        : "N/A";

    const smsDelivered = detail.sms_status.toLowerCase() === "delivered";
    const bannerColor = detail.is_flagged ? "#C52F37" : "#2B8132";

    return (
        <div
            role="dialog"
            aria-modal="true"
            onClick={onClose}
            className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
            <div
                onClick={(e) => e.stopPropagation()}
                className="w-full max-w-lg rounded-3xl bg-white p-6 shadow-xl border-3"
                style={{ borderColor: bannerColor }}
            >
                {/* header */}
                <div className="flex items-center justify-between">
                    <h3 className="text-2xl font-bold text-neutral-900">
                        {detail.modal_title}
                    </h3>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Close modal"
                        className="cursor-pointer rounded-lg p-1 text-neutral-700 hover:bg-neutral-100"
                    >
                        <X className="h-5 w-5" />
                    </button>
                </div>

                {/* person details */}
                <div className="mt-6">
                    <div className="text-xl font-bold text-neutral-900 uppercase">
                        {name}
                    </div>
                    <div className="mt-0.5 text-lg font-semibold text-neutral-800">
                        {detail.code_label}: {code}
                    </div>
                    <div className="text-lg text-neutral-700">{group}</div>
                </div>

                {/* time + scan attempts */}
                <div className="mt-5 flex items-center justify-between border-b border-neutral-200 pb-4 text-lg text-neutral-800">
                    <span>Time: {detail.time_label}</span>
                    <span>Scan attempts: {detail.scan_attempts}</span>
                </div>

                {/* unif confidence, exemption, sms status */}
                <div className="mt-4 space-y-1.5 border-b border-neutral-200 pb-4 text-lg text-neutral-800">
                    <div className="flex items-center gap-2">
                        <span
                            aria-hidden="true"
                            className="inline-block h-2.5 w-2.5 shrink-0 rounded-full"
                            style={{
                                backgroundColor: detail.uniform_status
                                    ? isCompliant
                                        ? "#2B8132"
                                        : "#C52F37"
                                    : "#A3A3A3",
                            }}
                        />
                        <span>
                            Uniform:{" "}
                            <span
                                style={{
                                    color: detail.uniform_status
                                        ? isCompliant
                                            ? "#2B8132"
                                            : "#C52F37"
                                        : undefined,
                                }}
                            >
                                {uniformText}
                            </span>
                        </span>
                    </div>

                    <div>Exemptions: {detail.exemption_label}</div>

                    <div>
                        SMS Notification:{" "}
                        <span
                            style={{
                                color: smsDelivered ? "#2B8132" : undefined,
                            }}
                        >
                            {detail.sms_status}
                        </span>
                    </div>
                </div>

                {/* approval/flagged */}
                <div className="mt-5 text-center">
                    <div
                        className="text-2xl font-extrabold tracking-wide uppercase"
                        style={{ color: bannerColor }}
                    >
                        {detail.is_flagged ? "ENTRY FLAGGED" : "ENTRY APPROVED"}
                    </div>
                    <div className="mt-1 text-lg text-neutral-800">
                        {detail.is_flagged ? "Flagged by: " : "Approved by: "}
                        <span className="font-semibold">
                            {detail.decided_by_label}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    );
}
