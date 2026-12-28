import { type JSX, useEffect } from "react";

import { router } from "@inertiajs/react";

import { toast } from "sonner";

import { Toaster } from "./shadcn/ui/sonner";

const toastTypes = ["success", "error", "warning", "info"] as const;

/** Time to reach the button, longer than the 4 seconds of a message without one. */
const TOAST_WITH_ACTION_DURATION = 8000;

type ToastType = (typeof toastTypes)[number];
type FlashData = Record<string, unknown>;

function isRecord(value: unknown): value is FlashData {
  return typeof value === "object" && value !== null;
}

function isToastType(value: unknown): value is ToastType {
  return typeof value === "string" && toastTypes.includes(value as ToastType);
}

interface ToastAction {
  label: string;
  url: string;
}

/**
 * The button of a flash message. Anything incomplete, or that leads out of the application, is ignored.
 */
function toastActionOf(value: unknown): ToastAction | null {
  if (!isRecord(value)) return null;

  const { label, url } = value;

  if (typeof label !== "string" || label === "" || typeof url !== "string" || url === "") {
    return null;
  }

  if (!URL.canParse(url, window.location.origin)) return null;

  const actionUrl = new URL(url, window.location.origin);

  return actionUrl.origin === window.location.origin ? { label, url: actionUrl.href } : null;
}

function showToast(type: ToastType, message: string, action: ToastAction | null = null): void {
  if (action === null) {
    toast[type](message);

    return;
  }

  toast[type](message, {
    action: {
      label: action.label,
      onClick: () => {
        router.visit(action.url);
      },
    },
    duration: TOAST_WITH_ACTION_DURATION,
  });
}

function showFlashToast(flashData: FlashData): void {
  const notification = flashData["notification"];

  if (isRecord(notification) && typeof notification["message"] === "string") {
    const notificationType = isToastType(notification["type"]) ? notification["type"] : "info";

    showToast(notificationType, notification["message"]);

    return;
  }

  if (isToastType(flashData["type"]) && typeof flashData["message"] === "string") {
    showToast(flashData["type"], flashData["message"], toastActionOf(flashData["action"]));

    return;
  }

  for (const toastType of toastTypes) {
    const message = flashData[toastType];

    if (typeof message === "string") {
      showToast(toastType, message);

      return;
    }
  }
}

export default function FlashToaster(): JSX.Element {
  useEffect(() => {
    return router.on("flash", (event) => {
      showFlashToast(event.detail.flash);
    });
  }, []);

  return <Toaster position="top-right" />;
}
