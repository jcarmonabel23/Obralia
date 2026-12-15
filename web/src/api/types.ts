export type Perm = 'access' | 'view' | 'view_all' | 'add_new' | 'edit' | 'delete' | 'download' | 'import' | 'approve' | 'close' | 'configure';

export interface CompanyRef {
  id: string; code: string; name: string; rif: string; brandColor: string | null; isDefault: boolean; isCompanyAdmin: boolean;
}
export interface ModuleRef {
  code: string; parentCode: string | null; name: string; description: string | null; icon: string | null; route: string;
  scope: 'company' | 'global' | 'platform'; order: number; isOffline: boolean; offlineMessage: string | null;
}
export interface SessionPayload {
  user: { id: string; name: string; email: string; position: string | null; isPlatformAdmin: boolean; mustChangePassword: boolean; preferences: Record<string, unknown> };
  sessionId: string;
  idleTimeout: number;
  companies: CompanyRef[];
  activeCompany: CompanyRef | null;
  isCompanyAdmin: boolean;
  permissions: Record<string, Perm[]>;
  modules: ModuleRef[];
  accessToken?: string;
  expiresIn?: number;
}
export interface Page<T> { data: T[]; meta: { total: number; page: number; perPage: number; lastPage: number } }
export type Currency = 'USD' | 'VES';
export type RateType = 'BCV' | 'PARALLEL';
export interface RateInfo { rate: string; date: string; source: string }
export type LatestRates = Record<RateType, RateInfo | null>;

export interface PriceBook {
  id: string; code: string; name: string; description: string | null; currency_code: Currency; price_date: string | null; source: string;
  is_default: boolean; is_active: boolean; materials_count?: number; equipment_count?: number; labor_count?: number; items_count?: number;
}
export type InputType = 'MATERIAL' | 'EQUIPMENT' | 'LABOR';
export interface Input {
  id: string; price_book_id: string; input_type: InputType; code: string; description: string; unit_code: string | null; family_id: string | null;
  family_name?: string | null; price: string; currency_code: Currency; waste_pct: string; depreciation: string; supplier: string | null;
  price_date: string | null; is_imported: boolean; national_pct: string; is_active: boolean; uses_count?: number;
}
export interface ItemLine {
  id: string; input_id: string; quantity: string; waste_pct: string | null; depreciation: string | null; order_list: number;
  input: Pick<Input, 'id' | 'input_type' | 'code' | 'description' | 'unit_code' | 'price' | 'currency_code' | 'waste_pct' | 'depreciation'>;
}
export interface ItemTemplate {
  id: string; price_book_id: string; code: string; covenin_code: string | null; description: string; unit_code: string | null;
  yield: string; yield_unit: string | null; reference_price: string | null; notes: string | null; is_active: boolean; lines_count?: number; lines?: ItemLine[];
}
export interface ApuLine { inputId: string; code: string; description: string; unit: string | null; quantity: string; price: string; originalPrice: string; originalCurrency: Currency; waste_pct?: string; depreciation?: string; total: string }
export interface Apu {
  yield: string; materials: ApuLine[]; materialsUnit: string; equipment: ApuLine[]; equipmentDay: string; equipmentUnit: string;
  labor: ApuLine[]; laborBase: string; socialBenefitsPct: string; socialBenefits: string; bonuses: { name: string; workers: string; amount: string; total: string }[];
  bonusesTotal: string; laborDay: string; laborUnit: string; directCost: string; adminPct: string; admin: string; utilityPct: string; utility: string;
  financingPct: string; financing: string; unitPrice: string; manHoursPerUnit: string; warnings: string[];
  currency?: Currency; rateType?: RateType; rate?: string | null; rateDate?: string | null;
}

export type ProjectStatus = 'BUDGET' | 'IN_PROGRESS' | 'SUSPENDED' | 'FINISHED' | 'CANCELLED';
export interface Equivalent { currency: Currency; subtotal: string; vat: string; total: string; rate: string; rateType: RateType; rateDate: string | null }
export interface Project {
  id: string; code: string; name: string; description: string | null; status: ProjectStatus; contract_number: string | null; client_name: string | null;
  client_rif: string | null; location: string | null; city: string | null; state: string | null; start_date: string | null; duration_days: number | null;
  budget_title: string | null; budget_date: string; price_book_id: string | null; currency_code: Currency; rate_type: RateType; budget_rate: string | null;
  budget_rate_date: string | null; social_benefits_pct: string; admin_pct: string; utility_pct: string; financing_pct: string; vat_pct: string;
  vat_application: 'TOTAL' | 'UTILITY'; hours_per_day: string; round_intermediate: boolean; unit_price_decimals: number; is_protected: boolean;
  subtotal: string; vat_amount: string; total: string; notes: string | null; items_count?: number; equivalent?: Equivalent | null;
}
export interface BudgetRow {
  id: string; row_type: 'CHAPTER' | 'ITEM'; number: string; alt_number: string | null; code: string | null; covenin_code: string | null; description: string;
  unit_code: string | null; quantity: string; yield: string; assumed_price: string | null; calculated_price: string; unit_price: string; total: string;
  social_benefits_pct: string | null; admin_pct: string | null; utility_pct: string | null; financing_pct: string | null;
  lines_count: number; chapter_id: string | null; notes: string | null;
}
export interface Budget {
  items: BudgetRow[]; itemsCount: number;
  chapters: { id: string | null; number: string; name: string; items: number; total: string; pct: string }[];
  warnings: { noApu: number; zeroPrice: number; zeroQuantity: number; assumed: number };
  costs: { materials: string; equipment: string; labor: string; indirect: string; assumed: string };
  totals: { subtotal: string; vatPct: string; vatApplication: 'TOTAL' | 'UTILITY'; vat: string; total: string; equivalent: Equivalent | null };
}
export interface ProjectInputRow {
  id: string; input_type: InputType; code: string; description: string; unit_code: string | null; price: string; currency_code: Currency; waste_pct: string;
  depreciation: string; family_name: string | null; from_book: boolean; uses: number; quantity: string; total: string; incidence: string;
}
export interface ProjectInputs { data: ProjectInputRow[]; totals: Record<InputType | 'ALL', string> }
export interface BudgetItemDetail extends BudgetRow {
  lines: { project_input_id: string; quantity: string; waste_pct: string | null; depreciation: string | null; input: ItemLine['input'] }[];
}

// --- Cronograma ---------------------------------------------------------------------------------
export type DepType = 'FS' | 'SS';
export interface Predecessor { id: string; number: string; type: DepType; pct: string; lag: number }
export interface ScheduleSummary {
  start: string; startAssumed: boolean; finish: string | null; workDays: number; calendarDays: number; contractDays: number | null;
  deadline: string | null; overrun: number; workWeek: number[]; holidays: string[]; tasks: number; dependencies: number; capped: number;
  baseline: { id: string; name: string; finish: string; delay: number } | null;
}
export interface ScheduleProject { id: string; code: string; name: string; status: ProjectStatus; currency_code: Currency; start_date: string | null; duration_days: number | null }
export interface GanttRow {
  id: string; row_type: 'CHAPTER' | 'ITEM'; number: string; description: string; start: string | null; finish: string | null;
  code?: string | null; unit_code?: string | null; quantity?: string; yield?: string; crews?: string; auto_days?: number; duration_days?: number | null;
  days?: number; min_start?: string | null; float?: number; critical?: boolean; predecessors?: Predecessor[];
  baseline?: { start: string; finish: string; delay: number } | null;
}
export interface Baseline { id: string; name: string; start_date: string; finish_date: string; is_active: boolean; created_at: string }
export interface Gantt { summary: ScheduleSummary; rows: GanttRow[]; baselines: Baseline[] }
export type PeriodUnit = 'WEEK' | 'MONTH';
export interface CashPeriod {
  key: string; amount: string; pct: string; cumulative: string; cumulativePct: string;
  baseAmount?: string; baseCumulative?: string; baseCumulativePct?: string;
  actualAmount?: string; actualCumulative?: string; actualCumulativePct?: string;
}
export interface Cashflow {
  summary: ScheduleSummary; unit: PeriodUnit; periods: CashPeriod[]; total: string;
  baseline: { name: string; total: string; currency: Currency } | null;
  actual: { total: string; pct: string; until: string } | null;
  rows: { id: string; row_type: 'CHAPTER' | 'ITEM'; number: string; description: string; total: string; amounts: Record<string, string> }[];
}
export interface Histogram { days: number; peak: number; values: { peak: number; days: number }[] }
export interface ResourceRow extends Histogram { id: string; input_type: 'LABOR' | 'EQUIPMENT'; code: string; description: string }
export interface Resources {
  summary: ScheduleSummary; unit: PeriodUnit; periods: { key: string; workDays: number }[]; rows: ResourceRow[];
  totals: Record<'LABOR' | 'EQUIPMENT', Histogram>;
}

// --- Mediciones y valuaciones (fase 7) -----------------------------------------------------------
export interface PickerProject { id: string; code: string; name: string; status: ProjectStatus; currency_code: Currency; start_date: string | null;
  duration_days: number | null; subtotal: string; is_protected: boolean; client_name: string | null; city: string | null }
export interface ValProject { id: string; code: string; name: string; status: ProjectStatus; currency_code: Currency; subtotal?: string; vat_pct?: string;
  total?: string; is_protected: boolean; advance_pct?: string; rate_type?: RateType; start_date?: string | null; price_book_id?: string | null }
export type ValuationStatus = 'DRAFT' | 'SUBMITTED' | 'APPROVED';
export type DeductionBase = 'GROSS' | 'NET' | 'VAT';
export interface Deduction { id?: string; name: string; base: DeductionBase; pct: string; amount?: string }
export interface ValuationHeader {
  id: string; number: number; label: string | null; title: string; period_start: string; period_end: string; valuation_date: string; is_final: boolean;
  status: ValuationStatus; currency_code: Currency; vat_pct: string; advance_pct: string; gross: string; amortization: string; net: string; vat: string;
  deductions: string; payable: string; rate_type: RateType; rate: string | null; rate_date: string | null; submitted_at: string | null; approved_at: string | null;
  return_reason: string | null; notes: string | null; created_by: string | null; submitted_by: string | null; approved_by: string | null;
  people: { createdBy: string | null; submittedBy: string | null; approvedBy: string | null };
}
export interface AdvanceStatus { pct: string; agreed: string; received: string; amortized: string; balance: string }
export interface ValuationsOverview {
  contract: { original: string; changes: string; orders: number; subtotal: string; vatPct: string; total: string; protected: boolean; valued: string; valuedPct: string; remaining: string };
  advance: AdvanceStatus; canCreate: boolean; valuations: ValuationHeader[];
}
export interface ValuationRow {
  id: string; row_type: 'CHAPTER' | 'ITEM'; number: string; description: string; code?: string | null; unit_code?: string | null; unit_price?: string;
  origin?: ItemOrigin; original?: string; changes?: string; budget?: string; previous?: string; quantity?: string; accumulated?: string; remaining?: string; pct?: string | null; previousAmount?: string;
  amount?: string; accumulatedAmount?: string; measured?: string | null; exceeds?: boolean;
}
export interface ValuationDetail {
  valuation: ValuationHeader; rows: ValuationRow[]; deductions: Deduction[];
  summary: { original: string; changes: string; contract: string; previous: string; current: string; accumulated: string; accumulatedPct: string; remaining: string; over: number; pendingMeasurements: number;
    advance: { pct: string; received: string; previous: string; current: string; balance: string } };
  equivalent: { currency: Currency; rate: string; rateType: RateType; rateDate: string | null; estimated: boolean; gross: string; net: string; vat: string; deductions: string; payable: string } | null;
}
export interface AdvanceRow { id: string; received_on: string; reference: string | null; amount: string; notes: string | null }
export interface MeasurementSummaryRow { id: string; row_type: 'CHAPTER' | 'ITEM'; number: string; description: string; code?: string | null; unit_code?: string | null; origin?: ItemOrigin;
  budget?: string; approved?: string; draft?: string; count?: number; valued?: string; pct?: string | null }
export interface MeasurementRow {
  id: string; budget_item_id: string; measured_on: string; description: string | null; length: string | null; width: string | null; height: string | null;
  times: string; quantity: string; status: 'DRAFT' | 'APPROVED'; valuation_id: string | null; created_by: string | null; item_description: string; unit_code: string | null;
  item_code: string | null; valuation_number: number | null; valuation_label: string | null; valuation_status: ValuationStatus | null;
  created_by_name: string | null; approved_by_name: string | null;
}

// --- Fase 8: aumentos, disminuciones y obras extras ---
export type ItemOrigin = 'ORIGINAL' | 'EXTRA' | 'ADDITIONAL';
export type ChangeKind = 'INCREASE' | 'DECREASE' | 'EXTRA';
export interface ContractTotals {
  original: string; increases: string; decreases: string; extras: string; changes: string; subtotal: string; vat: string; total: string; variationPct: string; orders: number;
}
export interface ChangeOrderHeader {
  id: string; number: number; name: string; title: string; order_date: string; reason: string | null; status: ValuationStatus;
  increases: string; decreases: string; extras: string; net: string; submitted_at: string | null; approved_at: string | null; return_reason: string | null;
  notes: string | null; created_by: string | null; submitted_by: string | null; approved_by: string | null;
  people: { createdBy: string | null; submittedBy: string | null; approvedBy: string | null };
}
export interface ChangeOrdersOverview { contract: ContractTotals; canCreate: boolean; orders: ChangeOrderHeader[] }
export interface ChangeOrderRow {
  id: string; row_type: 'CHAPTER' | 'ITEM'; number: string; description: string; code?: string | null; unit_code?: string | null; origin?: ItemOrigin;
  unit_price?: string; original?: string; changes?: string; quantity?: string; contracted?: string; change?: string; after?: string; kind?: ChangeKind | null;
  amount?: string; valued?: string; own_extra?: boolean; below_valued?: boolean; change_order_number?: number | null;
}
export interface ChangeOrderDetail {
  order: ChangeOrderHeader; rows: ChangeOrderRow[];
  summary: { original: string; previousChanges: string; before: string; increases: string; decreases: string; extras: string; net: string; after: string; variationPct: string; currency: Currency };
}

// --- Reconsideraciones ---------------------------------------------------------------------------
export type EscalationMethod = 'POLYNOMIAL' | 'INPUTS' | 'EXCHANGE';
export type EscProject = ValProject & { budget_date: string; budget_rate: string | null; budget_rate_date: string | null; advance_pct: string };
export interface EscalationCheck { code: string; level: 'error' | 'warning'; message: string; items: string[] }
export interface EscalationHeader {
  id: string; number: number; name: string; valuation_id: string; method: EscalationMethod; methodLabel: string; escalation_date: string;
  base_month: string | null; current_month: string | null; base_rate: string | null; current_rate: string | null; status: ValuationStatus;
  valued: string; amortization: string; gross: string; advance_share: string; variation: string;
  submitted_at: string | null; approved_at: string | null; return_reason: string | null; notes: string | null;
  created_by: string | null; submitted_by: string | null; approved_by: string | null;
  valuation: { id: string; name: string; period_start: string; period_end: string } | null;
  people: { createdBy: string | null; submittedBy: string | null; approvedBy: string | null };
}
export interface EscalationsOverview {
  methods: EscalationMethod[];
  valuations: { id: string; number: number; name: string; period_start: string; period_end: string; gross: string; amortization: string; escalations: Partial<Record<EscalationMethod, string>> }[];
  escalations: EscalationHeader[];
  totals: { approved: string; pending: string; currency: Currency };
}
export interface EscalationFamily { id: string; family_id: string | null; code: string | null; description: string; coefficient: string; base_value: string | null; current_value: string | null; amount: string; variation: string }
export interface EscalationInput { id: string; project_input_id: string; code: string; description: string; unit_code: string | null; currency_code: Currency; quantity: string; base_value: string; current_value: string }
export interface EscalationItem { id: string; budget_item_id: string; code: string; description: string; unit_code: string | null; quantity: string; base_value: string; current_value: string; amount: string; variation: string }
export interface EscalationDetail {
  escalation: EscalationHeader; families: EscalationFamily[]; inputs: EscalationInput[]; items: EscalationItem[]; checks: EscalationCheck[];
  summary: { valued: string; amortization: string; gross: string; advanceShare: string; variation: string; advancePct: string; variationPct: string; currency: Currency };
}

// --- Cierre de obra ------------------------------------------------------------------------------
export type ClosingProject = ValProject & { duration_days: number | null; contract_number: string | null; client_name: string | null };
export interface ClosingHeader {
  id: string; closing_date: string; completion_date: string; acceptance_date: string | null; observations: string | null; notes: string | null;
  status: ValuationStatus; rate_type: RateType; rate: string | null; rate_date: string | null; submitted_at: string | null; approved_at: string | null;
  return_reason: string | null; created_by: string | null; submitted_by: string | null; approved_by: string | null;
  people: { createdBy: string | null; submittedBy: string | null; approvedBy: string | null };
}
export interface ClosingRow {
  id: string; row_type: 'CHAPTER' | 'ITEM'; number: string; description: string; code?: string | null; unit_code?: string | null; unit_price?: string; origin?: ItemOrigin;
  original?: string; changes?: string; contracted?: string; valued?: string; pending?: string; contracted_amount?: string; valued_amount?: string; pending_amount?: string;
}
export interface ClosingSummary {
  original: string; increases: string; decreases: string; extras: string; contract: string; valued: string; executionPct: string; unexecuted: string;
  escalations: string; recognized: string; advanceReceived: string; advanceAmortized: string; advancePending: string; net: string; vat: string;
  deductions: string; payable: string; retentions: { name: string; amount: string }[]; balance: string; currency: Currency; valuations: number; finalValuation: boolean;
}
export interface ClosingDetail {
  closing: ClosingHeader | null; canCreate: boolean; createHint: string | null; rows: ClosingRow[]; summary: ClosingSummary; checks: EscalationCheck[];
  valuationsList: { id: string; name: string; period_start: string; period_end: string; is_final: boolean; gross: string; amortization: string; payable: string }[];
  escalationsList: { id: string; name: string; method: EscalationMethod; variation: string }[];
  equivalent: { rate: string; date: string; estimated: boolean; currency: Currency; contract: string; valued: string; balance: string } | null;
}
