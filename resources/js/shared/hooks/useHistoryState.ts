import type { Dispatch, SetStateAction } from "react";
import { useEffect, useEffectEvent, useState } from "react";

import { router } from "@inertiajs/react";

interface UseHistoryStateReturn<Value> {
  isRestored: boolean;
  setValue: Dispatch<SetStateAction<Value>>;
  value: Value;
}

/**
 * A state that is still there when the person goes to another page and comes back with the history.
 * It is saved once, when a visit starts: Inertia's `useRemember` saves it on every change and loses the ones made
 * while a partial reload is being applied.
 *
 * @param shouldSave Whether the value is worth saving, so a long list does not write one entry per row.
 */
export function useHistoryState<Value>(
  key: string,
  initialValue: Value,
  shouldSave: (value: Value) => boolean = () => true,
): UseHistoryStateReturn<Value> {
  const [restoredValue] = useState<undefined | Value>(() => router.restore<Value>(key));
  const [value, setValue] = useState<Value>(restoredValue ?? initialValue);

  const save = useEffectEvent(() => {
    if (shouldSave(value)) router.remember(value, key);
  });

  useEffect(
    () =>
      router.on("before", (event) => {
        const { async: isAsync, prefetch: isPrefetch } = event.detail.visit;

        if (!isAsync && !isPrefetch) save();
      }),
    [],
  );

  return { isRestored: restoredValue !== undefined, setValue, value };
}
