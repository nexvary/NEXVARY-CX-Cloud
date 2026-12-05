import { useTranslation } from 'react-i18next';

export interface ExtensionChoice { number: string; description: string | null }

interface Props {
  id: string;
  label: string;
  value: string;
  extensions: ExtensionChoice[];
  onChange: (value: string) => void;
}

export default function ExtensionSelect({ id, label, value, extensions, onChange }: Props) {
  const { t } = useTranslation();
  return (
    <div>
      <label className="nx-label" htmlFor={id}>{label}</label>
      <select id={id} className="nx-input" value={value} onChange={event => onChange(event.target.value)}>
        <option value="">{t('business_hours.no_destination')}</option>
        {value && !extensions.some(extension => extension.number === value) && (
          <option value={value}>{t('business_hours.unavailable_destination', { number: value })}</option>
        )}
        {extensions.map(extension => (
          <option key={extension.number} value={extension.number}>
            {extension.number}{extension.description ? ` · ${extension.description}` : ''}
          </option>
        ))}
      </select>
    </div>
  );
}
